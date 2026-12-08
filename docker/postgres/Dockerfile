FROM postgres:18

RUN bash -c 'echo -e "C.UTF-8 UTF-8\nen_US.UTF-8 UTF-8\nfr_FR.UTF-8 UTF-8" > /etc/locale.gen' && \
    locale-gen


# Install PostGIS for geolocation features
RUN apt-get update && \
    apt-get install -y postgis postgresql-18-postgis-3 && \
    apt-get clean && \
    rm -rf /var/lib/apt/lists/*


# Major version upgrade: follow recipes/postgres-18.md in the shared Claude folder (host ../claude-shared)


# Trouble shooting corrupted password for user hellomedia

# # Access the PostgreSQL container
# docker exec -it <container_name> psql -U hellomedia

# # Check if user exists
# \du

# # Change the password for user 'hellomedia'
# ALTER USER hellomedia WITH PASSWORD '000000';
