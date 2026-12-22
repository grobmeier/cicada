#!/bin/sh
set -eu
cp -R /suite/apps /tmp/
for mode in cicada automatic production; do
    cp /native/Cicada.php /native/CicadaCompiler.php /native/cicada "/tmp/apps/$mode/"
done
chmod -R a+rX /tmp/apps
mkdir /tmp/auto /tmp/routes
chown www-data /tmp/auto
for job in hello json mixed shared distinct missing large; do
    WORKLOAD="$job" php /tmp/apps/production/cicada compile --source /tmp/apps/production/build.php --cache "/tmp/routes/$job.php" >&2
done
chmod 0555 /tmp/routes
mkdir /tmp/cache
chown www-data /tmp/cache
cat >/tmp/pool.conf <<'EOF'
[global]
error_log = /proc/self/fd/2
daemonize = no
EOF
port=9010
for pool in plain cicada flight slim cached automatic production; do
    port=$((port+1))
    cat >>/tmp/pool.conf <<EOF
[$pool]
user = www-data
group = www-data
listen = 127.0.0.1:$port
pm = static
pm.max_children = 4
access.log = /tmp/$pool.log
access.format = "%{HTTP_X_BATCH}e %p %{bytes}M %{microseconds}d %s"
catch_workers_output = yes
EOF
done
exec php-fpm -F -y /tmp/pool.conf -d opcache.enable=1 -d opcache.validate_timestamps=0 -d opcache.file_update_protection=0 -d display_errors=0 -d log_errors=1 -d error_reporting=-1
