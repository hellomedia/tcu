#!/bin/sh

# Identical in every project, reference copy in shared packs/Deploy.
# Everything project-specific lives in bin/deploy.conf (see deploy.conf.dist and the README).
#
# Deploy to live:
#
#     $ bin/deploy.sh
#
# Deploy to staging (projects with STAGING=true):
#
#     $ bin/deploy.sh --track=staging
#
# Build on the host instead of the docker php container:
#
#     $ bin/deploy.sh --no-docker
#
# If deployment breaks the site, roll back by activating the previous release:
#
#     $ ssh <DEPLOY_USER>@<HOST> doas <ACTIVATE_SCRIPT> <PROJECT> live <YEAR><MONTH><DATE>-<HOUR><MINUTE><SECOND>
#
#     (releases are in <REMOTE_ROOT>/<track>/releases/; the activate script prints this command
#     with the previous release at the end of each deploy)


set -e
set -u

# The track used to come from a TRACK environment variable. Refuse it rather than ignore it:
# "TRACK=staging bin/deploy.sh" would otherwise deploy to live.
if [ -n "${TRACK:-}" ]; then
    echo "TRACK environment variable is not read any more: use bin/deploy.sh --track=$TRACK"
    exit 1
fi

TRACK=live
DOCKER=1

for arg in "$@"; do
    case $arg in
        --track=*) TRACK=${arg#--track=} ;;
        --no-docker) DOCKER=0 ;;
        *) echo "Unknown argument: $arg"; exit 1 ;;
    esac
done

LOCAL_REPO=$(git rev-parse --show-toplevel 2>/dev/null || pwd)
CONF=$LOCAL_REPO/bin/deploy.conf


# Project settings: defaults, overridden by bin/deploy.conf

PROJECT=
REPO=
HOST=hopia.hellokot.be
DEPLOY_USER=deploy
BRANCH=main
# Server layout. Empty here because the default uses PROJECT, known only once bin/deploy.conf is
# read: /data/$PROJECT/www, set right after it
REMOTE_ROOT=
# Activation on the server: activate-release shared by every project
ACTIVATE_SCRIPT=/usr/local/sbin/activate-release.sh
# What activate-release does, written into the release (.activate-release.conf, see
# release_settings below). JAIL empty = PROJECT, set after reading bin/deploy.conf
JAIL=
WORKERS=false
# app:stats:create after the migrations
STATS=false
SHARED_DIRS="var/sessions var/log public/media/cache public/uploads"
# Live: always APP_ENV=prod, without dev dependencies
LIVE_DATA_FIXTURES=false
# Staging track (bin/deploy.sh --track=staging): always APP_ENV=staging. To make staging behave
# differently, change the staging env (when@staging blocks, bundles.php), not the env it runs
STAGING=false
STAGING_DEV_DEPENDENCIES=false
STAGING_DATA_FIXTURES=true
# Build
FIXTURE_IMAGES_DIR=src/DataFixtures/images
DOCKER_SERVICE=php
DOCKER_USER=www-data
DOCKER_WORKDIR=/data/www
MINIFY_BINARY=

# run a shell command in the build directory (docker php container, or host with --no-docker)
build_run () {
    $COMMAND_PREFIX "cd $BUILD_DIR && $*"
}

# Default build, for an AssetMapper project. A project with other steps defines its own build ()
# in bin/deploy.conf. Runs inside the clone ($TMP_REPO is the current directory).
build () {
    build_run "$COMPOSER install $COMPOSER_INSTALL_ARGS"

    # the local .env.local only lets bin/console boot during the build (it never reaches the
    # server: rsync excludes it); APP_ENV is given on each command line
    cp "$LOCAL_REPO/.env.local" ./

    build_run "APP_ENV=$BUILD_APP_ENV bin/console importmap:install"

    # sensiolabs/minify-bundle: copy the binary used by asset-map:compile, to avoid a download
    if [ -n "$MINIFY_BINARY" ]; then
        build_run "mkdir -p var/minify && cp $MINIFY_BINARY var/minify"
    fi

    # cache:warmup before asset-map:compile: Symfony UX Translator dumps its JS translations into
    # var/translations on warmup, and assets/translator.js imports them. Harmless without it.
    # https://symfony.com/bundles/ux-translator/current/index.html
    build_run "APP_ENV=$BUILD_APP_ENV bin/console cache:warmup"
    build_run "APP_ENV=$BUILD_APP_ENV bin/console asset-map:compile"
}

# Default lint, run on the build after build () and dump-autoload: the release's own env (prod or
# staging), its dependencies (with or without dev) and its final autoloader, so a template using a
# dev-only Twig function or a class missing from the classmap fails here, before the final sync
# and the activation. Folders that don't exist are skipped. A project with other paths (or a second
# kernel) defines its own lint () in bin/deploy.conf.
# The server only lints what depends on it: the container with its env vars (activate-release).
# https://symfony.com/doc/current/templates.html#linting-twig-templates
# https://symfony.com/doc/current/translation.html#translation-linting
lint () {
    build_run "APP_ENV=$BUILD_APP_ENV bin/console lint:container"
    yaml_paths=config
    if [ -d translations ]; then
        yaml_paths="$yaml_paths translations"
    fi
    build_run "APP_ENV=$BUILD_APP_ENV bin/console lint:yaml $yaml_paths --parse-tags"
    if [ -d templates ]; then
        build_run "APP_ENV=$BUILD_APP_ENV bin/console lint:twig templates"
    fi
    if [ -d translations ]; then
        build_run "APP_ENV=$BUILD_APP_ENV bin/console lint:translations"
    fi
}

if [ ! -f "$CONF" ]; then
    echo "Missing $CONF: copy deploy.conf.dist from the Deploy pack and fill it in"
    exit 1
fi
. "$CONF"

for var in PROJECT REPO HOST; do
    eval "value=\${$var}"
    if [ -z "$value" ]; then
        echo "$var is not set in $CONF"
        exit 1
    fi
done

# Server layout and jail: set after reading PROJECT from $CONF above
REMOTE_ROOT=${REMOTE_ROOT:-/data/$PROJECT/www}
JAIL=${JAIL:-$PROJECT}

# activate-release refuses anything else, but only once the build is over: check now
for var in WORKERS STATS; do
    eval "value=\${$var}"
    case $value in
        true|false) ;;
        *) echo "$var must be true or false in $CONF"; exit 1 ;;
    esac
done


# Track

# The server keeps the previous release's vendor/ (copied before rsync), so the same install args
# on every deploy of a track keep the rsync small.
case $TRACK in
    live)
    BUILD_APP_ENV=prod
    DEV_DEPENDENCIES=false
    DATA_FIXTURES=$LIVE_DATA_FIXTURES
    ;;
    staging)
    if [ "$STAGING" != true ]; then
        echo "$PROJECT has no staging track (STAGING=true in $CONF to enable it)"
        exit 1
    fi
    BUILD_APP_ENV=staging
    DEV_DEPENDENCIES=$STAGING_DEV_DEPENDENCIES
    DATA_FIXTURES=$STAGING_DATA_FIXTURES
    ;;
    *)
    echo "Unknown track: $TRACK"
    exit 1
    ;;
esac

if [ "$DEV_DEPENDENCIES" = true ]; then
    COMPOSER_INSTALL_ARGS="--no-scripts"
    DUMP_AUTOLOAD_ARGS=""
else
    COMPOSER_INSTALL_ARGS="--no-scripts --no-dev"
    DUMP_AUTOLOAD_ARGS="--no-dev"
fi

RELEASE_NAME=$(date +"%Y%m%d-%H%M%S")
PREFIX=$REMOTE_ROOT/$TRACK
DEST=$PREFIX/releases/$RELEASE_NAME

# Data fixtures: their sample photos are shipped, or kept off the server (excluded from rsync and
# removed from the copy of the previous release). Loading them is checked after the build.
if [ "$DATA_FIXTURES" = true ]; then
    FIXTURE_IMAGES_EXCLUDE=""
    RM_FIXTURE_IMAGES=""
else
    FIXTURE_IMAGES_EXCLUDE="--exclude /$FIXTURE_IMAGES_DIR"
    RM_FIXTURE_IMAGES="; rm -rf $DEST/$FIXTURE_IMAGES_DIR"
fi

# inside the project directory, which the docker php container mounts at $DOCKER_WORKDIR
TMP_REPO=$(TMPDIR=$LOCAL_REPO mktemp -d -t "$PROJECT-deploy.XXXXX")

# silence composer noise warning: "could not detect the root package version" (releases have no .git)
# https://getcomposer.org/doc/articles/troubleshooting.md#root-package-version-detection
COMPOSER="COMPOSER_ROOT_VERSION=1.0.0 ./composer.phar"

# build inside docker
COMMAND_PREFIX="docker compose -f $LOCAL_REPO/docker-compose.yaml exec --user=$DOCKER_USER $DOCKER_SERVICE sh -c"
BUILD_DIR=$DOCKER_WORKDIR/$(basename "$TMP_REPO")

if [ "$DOCKER" = 0 ]; then
    COMMAND_PREFIX='sh -c'
    BUILD_DIR=$TMP_REPO
fi


# Exit handling

# Exit status.
# Every command ends with a number: 0 means success, anything else means failure.
# The shell keeps the last one in the variable $?.

# Where 130 and 143 come from. Each signal has a number: INT is 2 and TERM is 15. By convention, a program killed by signal N ends with
# status 128 + N: 128 + 2 = 130 for Ctrl-C, 128 + 15 = 143 for kill. Any non-zero number would do here. These are just the standard values,
# the same ones you'd see from echo $? after pressing Ctrl-C on a command.

# Why pass them explicitly. When a signal arrives, the command that was running didn't finish, so $? still holds the status of whatever ran
# before it. That's often 0. Without the argument, cleanup could read 0 after a Ctrl-C and show "Deployment successful". Passing 130 or 143
# tells cleanup for certain that the deploy failed.

trap 'cleanup 130' INT     # INT = INTERRUPT : on Ctrl-C, run "cleanup 130"
trap 'cleanup 143' TERM    # TERM = TERMINATE : on kill, run "cleanup 143"
trap cleanup EXIT          # when the script ends, however it ends: run "cleanup"

banner () {
    set +x
    # Display text in a full-width colored banner
    esc="$1"; shift
    text="$*"
    cols=$(( $(tput cols) - 4 ))
    pad=$(( (cols-${#text})/2 ))
    [ $pad -lt 0 ] && pad=0
    # \033[K (erase to end of line) paints the rest of each line in the
    # background colour. Without it only the printed characters are coloured,
    # and the lines look full width only when the terminal is scrolling (its
    # new rows take the current background): true at the end of the deploy,
    # not for the start banner in a terminal that isn't full yet
    printf '\n%b\033[K\n%*s%s\033[K\n\033[K\033[0m\n' "$esc" $pad "" "$text"
    set -x
}

cleanup () {
    status=${1:-$?}
    trap "" INT TERM EXIT
    rm -rf "$TMP_REPO"
    if [ $status -eq 0 ]; then
        banner "\033[42;97m" "Deployment successful -- $PROJECT -- $TRACK -- $RELEASE_NAME"
    else
        banner "\033[41;97m" "Deployment failed -- $PROJECT -- $TRACK"
    fi
    kill -- -$$
}

check_docker () {
    if [ "$DOCKER" = 1 ] && ! output=$($COMMAND_PREFIX "cd $BUILD_DIR && php -v" 2>&1); then
        printf '%s\n' "$output"
        banner "\033[41;97m" "Docker $DOCKER_SERVICE container check failed: $(printf '%s\n' "$output" | head -n 1)"
        exit 1
    fi
}

local_clone () {
    if git -C "$LOCAL_REPO" rev-parse --git-dir >/dev/null 2>&1; then
        git clone "$REPO" "$TMP_REPO" --depth=1 "--branch=$BRANCH" "--reference=$LOCAL_REPO"
    else
        git clone "$REPO" "$TMP_REPO" --depth=1 "--branch=$BRANCH"
    fi
    (
        cd "$TMP_REPO"
        if [ $TRACK = "live" ]; then
            git tag -a "release-$RELEASE_NAME" -m "tag live release $RELEASE_NAME"
        fi
    )
}

# Settings for activate-release, written into the release: activating it again later (rollback)
# replays them as they were. Plain KEY=value lines, one per shared folder. APP_ENV: the build's,
# activate-release checks that the server's .env.local sets the same.
# activate-release runs as root, so it parses this file instead of sourcing it.
release_settings () {
    # PHP of the build, major.minor (8.5): activate-release refuses a server running another one.
    # Patch versions don't matter. tr: docker compose exec may end lines with \r
    build_php=$(build_run "php -r 'echo PHP_VERSION;'" | tr -d '\r' | cut -d. -f1,2)
    case $build_php in
        [0-9]*.[0-9]*) ;;
        *) echo "Could not read the build's PHP version"; exit 1 ;;
    esac
    {
        echo "# Written by bin/deploy.sh, read by activate-release on the server"
        echo "TRACK=$TRACK"
        echo "APP_ENV=$BUILD_APP_ENV"
        echo "PHP_VERSION=$build_php"
        echo "JAIL=$JAIL"
        echo "WORKERS=$WORKERS"
        echo "STATS=$STATS"
        for dir in $SHARED_DIRS; do
            echo "SHARED_DIR=$dir"
        done
    } > .activate-release.conf
}

# Optimized autoloader, with the same dev dependencies as composer install. Done here rather than
# on the server, where composer install and dump-autoload used to run again: vendor/ reaches the
# server as built (rsync --delete), and the generated files hold no absolute path (all relative to
# __DIR__, checked 2026-12-17). Only exception, dev-only: phpstan/extension-installer's
# GeneratedConfig.php keeps the build path (nobody runs phpstan on the server).
dump_autoload () {
    build_run "$COMPOSER dump-autoload --classmap-authoritative $DUMP_AUTOLOAD_ARGS"
}

remote_init_dir () {
    ssh "$DEPLOY_USER@$HOST" "sh -c \"mkdir -p $DEST && chmod 755 $DEST && ( cd $PREFIX/current-release && find ./ \! -path './var/cache/*' | pax -pp -rw $DEST ) || true $RM_FIXTURE_IMAGES\""
}

rsync_local () {
    rsync -av \
        "$@" \
        --exclude /.git \
        --exclude /.hg \
        --exclude /var/cache \
        $FIXTURE_IMAGES_EXCLUDE \
        --exclude /.env\*local\* \
        ./ "$DEPLOY_USER@$HOST:$DEST/"
}

remote_activate () {
    if ! ssh -t "$DEPLOY_USER@$HOST" "doas $ACTIVATE_SCRIPT $PROJECT $TRACK \"$(basename $DEST)\""; then
        exit 1
    fi
}

# DATA_FIXTURES=true promises doctrine:fixtures:load works on the server: the bundle must be
# installed (in "require", or in "require-dev" with the dev dependencies) and enabled for this
# APP_ENV in config/bundles.php. Checked on the build, before the release is activated.
check_data_fixtures () {
    if [ "$DATA_FIXTURES" = true ] && ! build_run "APP_ENV=$BUILD_APP_ENV bin/console list doctrine --raw" | grep -q '^doctrine:fixtures:load '; then
        banner "\033[41;97m" "DATA_FIXTURES on $TRACK, but doctrine:fixtures:load is missing in APP_ENV=$BUILD_APP_ENV"
        echo "Install doctrine/doctrine-fixtures-bundle for this track (require, or require-dev with dev dependencies)"
        echo "and enable it for '$BUILD_APP_ENV' in config/bundles.php, or set $(echo $TRACK | tr a-z A-Z)_DATA_FIXTURES=false"
        exit 1
    fi
}

banner "\033[44;97m" "Starting deployment -- $PROJECT -- $TRACK"

check_docker
local_clone
remote_init_dir
wait
(
    cd "$TMP_REPO"

    release_settings
    rsync_local
    build
    dump_autoload
    lint
    check_data_fixtures
    wait
    rsync_local --delete
    remote_activate
)

# Do not exit with a failure here. At this point, deployment succeeded
if [ $TRACK = "live" ]; then
    (cd "$TMP_REPO" && git push origin --tags) || echo "WARNING: tag push failed, push release-$RELEASE_NAME by hand"
fi
