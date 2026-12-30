#!/bin/bash
# Egress allowlist firewall for the claude-code container.
#
# Default-deny on outbound traffic: only the domains listed below, DNS,
# localhost and the docker compose network (pgsql/php/nginx) are reachable.
# This is the structural defense against data exfiltration if the agent is
# ever manipulated by malicious content (prompt injection) — no network
# path out means secrets can't leave, whatever the agent is tricked into.
# Adapted from Anthropic's reference devcontainer:
# https://github.com/anthropics/claude-code/tree/main/.devcontainer
#
# Runs as root at container start (entrypoint.sh; requires NET_ADMIN,
# granted in docker-compose.yaml). Domain IPs are resolved once at start —
# if an allowed service rotates IPs mid-session and requests start failing,
# refresh with:   sudo /usr/local/bin/init-firewall.sh
#
# Same file in every project, except PROJECT_DOMAINS: see the shared recipe claude-firewall.md.
#
# To allow a new domain: add it below, then `docker compose build claude-code`
# (the script is baked into the image; the repo copy is only the source).
# Bare domains cover their www. twin automatically (and vice versa) —
# one entry per site is enough.
# Add domains deliberately — every entry is a potential exfiltration path.
set -euo pipefail

# Common to all projects: change it in the shared recipe too
COMMON_DOMAINS=(
    # Claude Code itself: API, login, telemetry
    api.anthropic.com
    claude.ai
    console.anthropic.com
    statsig.com
    sentry.io
    # GitHub, in case its address ranges (below) could not be fetched: the ranges themselves, for a
    # re-run of this script, and the Symfony Flex recipes
    api.github.com
    raw.githubusercontent.com
    # composer: package zips (api.github.com redirects there), not in GitHub's published ranges
    codeload.github.com
    # package registries (yarn + composer)
    registry.npmjs.org
    registry.yarnpkg.com
    repo.packagist.org
    packagist.org
    # AssetMapper's importmap:require: version lookup, then file download
    data.jsdelivr.com
    cdn.jsdelivr.net
    # official docs the agent consults while working
    symfony.com
    docs.claude.com
    postgresql.org
    wiki.postgresql.org
    doctrine-project.org
)

# Listed above, but their CDN changes address all the time: the addresses allowed at startup are also
# written to /etc/hosts, so that later lookups can't return a blocked one.
PINNED_DOMAINS=(
    repo.packagist.org
    packagist.org
    codeload.github.com
)

# This project only
PROJECT_DOMAINS=(
    tcuniversite.be
    # rankings
    mon-classement-tennis.be
    tennis.tppwb.be
)

# --- Gather IPs first (needs network, so before any DROP rule) -------------

# GitHub publishes its address ranges; allow git/api/web wholesale
# (composer dist downloads, gh api). https://api.github.com/meta
# Retried: without the ranges, most of GitHub stays blocked until the next start. Except on a 403 or 429:
# GitHub allows 60 anonymous requests per hour and IP address, trying again before the reset is useless.
# https://docs.github.com/en/rest/using-the-rest-api/rate-limits-for-the-rest-api
GH_RANGES=""
GH_HEADERS=$(mktemp)
GH_BODY=$(mktemp)
for delay in 1 2 4 8 0; do
    status=$(curl -sS --connect-timeout 10 --max-time 20 -D "$GH_HEADERS" -o "$GH_BODY" -w '%{http_code}' https://api.github.com/meta || true)
    if [ "$status" = 200 ]; then
        GH_RANGES=$(cat "$GH_BODY")
        break
    fi
    if [ "$status" = 403 ] || [ "$status" = 429 ]; then
        reset=$(tr -d '\r' < "$GH_HEADERS" | awk 'tolower($1) == "x-ratelimit-reset:" {print $2}')
        if [ -n "$reset" ]; then
            wait_minutes=$(( (reset - $(date +%s)) / 60 + 1 ))
            echo "init-firewall: GitHub's limit of requests per hour is reached, it resets in $wait_minutes min. Starting without its IP ranges." >&2
        else
            echo "init-firewall: GitHub refused the request ($status). Starting without its IP ranges." >&2
        fi
        break
    fi
    echo "init-firewall: GitHub IP ranges not received (HTTP $status)" >&2
    sleep "$delay"
done
rm -f "$GH_HEADERS" "$GH_BODY"

RESOLVED=""
for domain in "${COMMON_DOMAINS[@]}" "${PROJECT_DOMAINS[@]}"; do
    # each entry covers its www./bare twin automatically — sites answer
    # on both names and their DNS may differ. Only two-label entries get
    # a www. twin (api.anthropic.com stays exactly api.anthropic.com).
    variants="$domain"
    if [[ "$domain" == www.* ]]; then
        variants="$variants ${domain#www.}"
    elif [[ "$domain" != *.*.* ]]; then
        variants="$variants www.$domain"
    fi

    ips=""
    for variant in $variants; do
        ips="$ips $(dig +short A "$variant" | grep -E '^[0-9.]+$' || true)"
    done

    if [ -z "${ips// /}" ]; then
        echo "init-firewall: WARNING — could not resolve $domain (nor its www twin)" >&2
    fi
    RESOLVED="$RESOLVED $ips"
done

# Pin PINNED_DOMAINS. dig ignores /etc/hosts, so a re-run refreshes them. No sed -i: docker
# bind-mounts this file, it can be rewritten but not replaced.
HOSTS=$(grep -v '# init-firewall$' /etc/hosts || true)
echo "$HOSTS" > /etc/hosts
for domain in "${PINNED_DOMAINS[@]}"; do
    for ip in $(dig +short A "$domain" | grep -E '^[0-9.]+$' || true); do
        RESOLVED="$RESOLVED $ip"
        echo "$ip $domain # init-firewall" >> /etc/hosts
    done
done

# --- Build the allowlist set -----------------------------------------------

# create-if-missing + flush (not destroy/create: destroy fails once the
# set is referenced by live iptables rules, i.e. on every re-run)
ipset create -exist allowed-hosts hash:net
ipset flush allowed-hosts

if [ -n "$GH_RANGES" ]; then
    for cidr in $(echo "$GH_RANGES" | jq -r '(.git + .api + .web)[]' | grep -v ':'); do
        ipset add -exist allowed-hosts "$cidr"
    done
else
    echo "init-firewall: WARNING — could not fetch GitHub IP ranges" >&2
fi

for ip in $RESOLVED; do
    ipset add -exist allowed-hosts "$ip"
done

# --- Apply the rules -------------------------------------------------------

# The compose network (e.g. 172.18.0.0/16), so pgsql/php/nginx stay reachable
IFACE=$(ip route | awk '/default/ {print $5; exit}')
SUBNET=$(ip -o -f inet addr show "$IFACE" | awk '{print $4}')

iptables -F OUTPUT
iptables -F INPUT

iptables -A OUTPUT -o lo -j ACCEPT
# DNS (docker's embedded resolver). NB: this does not block DNS tunneling —
# accepted limitation of this threat model.
iptables -A OUTPUT -p udp --dport 53 -j ACCEPT
iptables -A OUTPUT -p tcp --dport 53 -j ACCEPT
iptables -A OUTPUT -d "$SUBNET" -j ACCEPT
iptables -A OUTPUT -m set --match-set allowed-hosts dst -j ACCEPT
iptables -A OUTPUT -m state --state ESTABLISHED,RELATED -j ACCEPT
iptables -P OUTPUT DROP

iptables -A INPUT -i lo -j ACCEPT
iptables -A INPUT -s "$SUBNET" -j ACCEPT
iptables -A INPUT -m state --state ESTABLISHED,RELATED -j ACCEPT
iptables -P INPUT DROP

# --- Verify ----------------------------------------------------------------

if curl -s --connect-timeout 5 https://example.com >/dev/null 2>&1; then
    echo "init-firewall: FAILED — example.com is still reachable, firewall not effective" >&2
    exit 1
fi
if ! curl -s --connect-timeout 10 https://api.anthropic.com >/dev/null 2>&1; then
    echo "init-firewall: FAILED — api.anthropic.com unreachable, allowlist broken" >&2
    exit 1
fi
echo "init-firewall: active — outbound restricted to allowlist + compose network"
