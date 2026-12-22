#!/bin/bash
# The stand of Mucronix Reviews (see README.md): a throwaway Joomla with a MySQL of its own. Not part of the package.
#
#   tests/stand/stand.sh setup <stand> <full package of Joomla .zip>   a new stand, left running
#   tests/stand/stand.sh up <stand>                                    starts a stand, stopping the one running
#   tests/stand/stand.sh down                                          stops the running stand
#
# One stand runs at a time: all of them use MySQL on 127.0.0.1:33998 and the web servers 127.0.0.1:8097-8102.
# Programs from the environment: PHP, MYSQLD, MYSQL (default: php, mysqld, mysql in PATH); LANGS — a Joomla 6 site
# with ru-RU and uk-UA whose language files are copied (only read; without it the stand has English only).
set -e
PHP=${PHP:-php}
MYSQLD=${MYSQLD:-mysqld}
MYSQL=${MYSQL:-mysql}

# A path as the Windows programs take it, where there is cygpath
win() { command -v cygpath >/dev/null && cygpath -m "$1" || echo "$1"; }

# The programs are found, or nothing starts: without mysql the stand running is not stopped, without mysqld this one
# does not start, and the checks would run on the database of another stand
need() {
  for v in "$@"; do
    command -v "${!v}" >/dev/null 2>&1 || { echo "stand.sh: $v not found: '${!v}' (give it, e.g. $v=/d/OSPanel1/modules/...)" >&2; exit 3; }
  done
}

# The MySQL answering on 33998 is that of the stand: SELECT @@datadir is its folder mysql-data (\ or / alike)
owns() {
  got=$("$MYSQL" -h127.0.0.1 -P33998 -uroot -N -r -e "SELECT @@datadir" 2>/dev/null | tr '\\' '/' | tr -s '/' | tr 'A-Z' 'a-z' | sed 's:/*$::')
  want=$(echo "$(win "$1")/mysql-data" | tr '\\' '/' | tr -s '/' | tr 'A-Z' 'a-z' | sed 's:/*$::')
  [ "$got" = "$want" ] || { echo "stand.sh: the database on 127.0.0.1:33998 is '${got:-none}', not that of $1 ('$want'): see $1/mysqld.log" >&2; exit 4; }
}

down() {
  "$MYSQL" -h127.0.0.1 -P33998 -uroot -e "SHUTDOWN" 2>/dev/null || true
  # The MySQL stopped before another starts: else the new one finds the port taken and the old one answers
  for i in $(seq 1 30); do "$MYSQL" -h127.0.0.1 -P33998 -uroot -e "SELECT 1" >/dev/null 2>&1 || break; sleep 1; done
  for p in 8097 8098 8099 8100 8101 8102; do
    if command -v taskkill >/dev/null; then
      pid=$(netstat -ano | grep "127.0.0.1:$p .*LISTENING" | awk '{print $5}' | head -1)
      [ -n "$pid" ] && taskkill //F //PID "$pid" >/dev/null 2>&1 || true
    else
      pkill -f "127.0.0.1:$p" 2>/dev/null || true
    fi
  done
  sleep 2
}

up() {
  d=$(win "$1")
  down
  "$MYSQLD" --no-defaults --datadir="$d/mysql-data" --port=33998 --bind-address=127.0.0.1 --mysqlx=OFF >"$1/mysqld.log" 2>&1 &
  for i in $(seq 1 60); do "$MYSQL" -h127.0.0.1 -P33998 -uroot -e "SELECT 1" >/dev/null 2>&1 && break; sleep 1; done
  # Six servers: php -S has one worker on Windows, the checks of requests sent at once need several
  for p in 8097 8098 8099 8100 8101 8102; do
    "$PHP" -d error_reporting=-1 -d log_errors=1 -d error_log="$d/php-errors.log" -S 127.0.0.1:$p -t "$d/site" >"$1/php-$p.log" 2>&1 &
  done
  sleep 2
  owns "$1"
  echo "up: $1"
}

setup() {
  dir=$1; zip=$2
  [ -e "$dir" ] && { echo "$dir exists"; exit 1; }
  mkdir -p "$dir/site"
  d=$(win "$dir")
  unzip -q "$zip" -d "$dir/site"
  find "$dir/site" -exec touch {} +
  down
  "$MYSQLD" --no-defaults --initialize-insecure --datadir="$d/mysql-data" >"$dir/init.log" 2>&1
  up "$dir"
  "$MYSQL" -h127.0.0.1 -P33998 -uroot -e "CREATE DATABASE stand CHARACTER SET utf8mb4; CREATE USER 'stand'@'%' IDENTIFIED BY 'stand-only-pass-1'; GRANT ALL ON stand.* TO 'stand'@'%';"
  "$PHP" "$d/site/installation/joomla.php" install --site-name=Stand --admin-user="Stand Admin" \
    --admin-username=standadmin --admin-password=stand-only-pass-1 --admin-email=standadmin@example.com \
    --db-type=mysqli --db-host=127.0.0.1:33998 --db-user=stand --db-pass=stand-only-pass-1 --db-name=stand \
    --db-prefix=st_ --db-encryption=0 --public-folder="" -n
  sed -i "s/public \$error_reporting = .*;/public \$error_reporting = 'maximum';/" "$dir/site/configuration.php"
  # php -S runs as cli-server: Joomla takes it for the command line and makes its base address of the path of the
  # request (Uri::base), so return addresses come out as index.php/index.php… — live_site fixes the base.
  # SEF stays on and URL rewriting off, as Joomla installs them: php -S rewrites nothing.
  sed -i "s|public \$live_site = '';|public \$live_site = 'http://127.0.0.1:8097';|" "$dir/site/configuration.php"
  if [ -n "$LANGS" ]; then
    for l in ru-RU uk-UA; do
      mkdir -p "$dir/site/language/$l" "$dir/site/administrator/language/$l"
      (cd "$LANGS/language/$l" && find . -type f ! -iname "*mucronix*" -exec cp --parents {} "$dir/site/language/$l/" \;)
      (cd "$LANGS/administrator/language/$l" && find . -type f ! -iname "*mucronix*" -exec cp --parents {} "$dir/site/administrator/language/$l/" \;)
    done
    "$PHP" "$d/site/cli/joomla.php" extension:discover -n
    "$PHP" "$d/site/cli/joomla.php" extension:discover:install -n
  else
    echo "LANGS is not set: English only"
  fi
  echo "setup done: $dir"
}

case "$1" in
  setup) need PHP MYSQLD MYSQL; setup "$2" "$3" ;;
  up) need PHP MYSQLD MYSQL; up "$2" ;;
  down) need MYSQL; down ;;
  *) sed -n '2,10p' "$0" ;;
esac
