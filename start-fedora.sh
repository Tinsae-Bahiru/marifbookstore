#!/usr/bin/env bash
# Local Fedora x86-64 demo. No system services or administrator access required.
set -euo pipefail
umask 077
project=$(cd "$(dirname "$0")" && pwd)
state="${XDG_DATA_HOME:-$HOME/.local/share}/maruf-bookstore"
mkdir -p "$state"
cd "$state"
exec 9>demo.lock
flock -n 9 || { echo 'The local demo is already running on http://127.0.0.1:8090/'; exit 1; }
if [[ ! -f extracted ]]; then
    mkdir -p packages
    if [[ ! -f packages/ready ]]; then
        dnf --repo=fedora --repo=updates download --destdir="$state/packages" php-cli php-common php-pdo php-mysqlnd mariadb-server mariadb mariadb-common mariadb-errmsg
        touch packages/ready
    fi
    for package in packages/*.rpm; do
        rpm -K "$package"
        rpm2cpio "$package" | cpio -idmu --quiet
    done
    touch extracted
fi
base="$state/usr"
socket="$state/db.sock"
if [[ ! -d data/mysql ]]; then
    "$base/bin/mariadb-install-db" --no-defaults --basedir="$base" --datadir="$state/data" --tmpdir="$state" --auth-root-authentication-method=normal > install.log 2>&1 || { cat install.log; exit 1; }
fi
"$base/libexec/mariadbd" --no-defaults --basedir="$base" --datadir="$state/data" --tmpdir="$state" --skip-networking --socket="$socket" --pid-file="$state/pid" >> database.log 2>&1 &
dbpid=$!
cleanup(){
    kill "$dbpid" 2>/dev/null || true
    wait "$dbpid" || true
}
trap cleanup EXIT
sql=("$base/bin/mariadb" --no-defaults -uroot --socket="$socket")
for attempt in {1..80}; do
    if "${sql[@]}" -e 'SELECT 1' &>/dev/null; then break; fi
    sleep .25
done
"${sql[@]}" -e 'SELECT 1' >/dev/null || { tail database.log; exit 1; }
export MARUF_DSN="mysql:unix_socket=$socket;dbname=maruf_bookstore;charset=utf8mb4"
unset MARUF_USER MARUF_PASSWORD
php=("$base/bin/php" -n -d extension_dir="$base/lib64/php/modules" -d extension=pdo -d extension=mysqlnd -d extension=pdo_mysql -d extension=curl -d upload_max_filesize=25M -d post_max_size=28M -d session.save_path="$state" -d log_errors=1)
export MARUF_FILES="$state/private"
if [[ ! -f initialized ]]; then
    "${sql[@]}" < "$project/maruf_bookstore.sql"
    "${php[@]}" "$project/seed.php" > accounts.txt
    "${php[@]}" "$project/seed-pdfs.php"
    touch initialized
fi
echo "Open http://localhost:8090/ · Press Ctrl+C to stop."
"${php[@]}" -S 127.0.0.1:8090 -t "$project/public"
