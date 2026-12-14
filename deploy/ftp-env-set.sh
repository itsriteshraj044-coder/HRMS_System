#!/usr/bin/env bash
# Sets one KEY=value in the server's .env over FTP(S), used by .github/workflows/server-env.yml.
#
#   ftp-env-set.sh KEY VALUE
#
# Env: FTP_HOST, FTP_USER, LFTP_PASSWORD, FTP_PROTO (ftps|ftp), FTP_DIR ('' or 'a/b/').
# A copy of the current file is uploaded as .env.backup first. The .env content is never printed.
set -euo pipefail

KEY=$1
VALUE=$2
[[ "$KEY" =~ ^[A-Z][A-Z0-9_]*$ ]] || { echo "::error::Invalid key"; exit 1; }
[[ "$VALUE" != *$'\n'* ]] || { echo "::error::Value must be one line"; exit 1; }

PROTO=${FTP_PROTO:-ftps}
DIR=${FTP_DIR:-}
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT

q() { local v="${1//\\/\\\\}"; printf '"%s"' "${v//\"/\\\"}"; }

lftp_run() {
    {
        echo "set cmd:fail-exit yes"
        echo "set net:timeout 30; set net:max-retries 4; set net:reconnect-interval-base 5"
        echo "set ftp:passive-mode true"
        if [ "$PROTO" = "ftps" ]; then
            echo "set ftp:ssl-force true; set ftp:ssl-protect-data true; set ftp:ssl-protect-list true; set ssl:verify-certificate no"
        else
            echo "set ftp:ssl-allow false"
        fi
        echo "open --env-password -u $(q "$FTP_USER") $(q "ftp://$FTP_HOST")"
        [ -n "$DIR" ] && echo "cd $(q "$DIR")"
        cat
    } > "$WORK/cmd.lftp"
    lftp -f "$WORK/cmd.lftp"
}

echo "get .env -o $(q "$WORK/env")" | lftp_run > /dev/null || { echo "::error::Could not download .env (is the application installed?)"; exit 1; }
[ -s "$WORK/env" ] || { echo "::error::.env is empty - refusing to change it"; exit 1; }
cp "$WORK/env" "$WORK/env.backup"

# Quote values that need it (spaces, #, quotes) the way Laravel's dotenv expects.
if [[ "$VALUE" =~ ^[A-Za-z0-9_./:@-]*$ ]]; then line="$KEY=$VALUE"; else
    v="${VALUE//\\/\\\\}"; line="$KEY=\"${v//\"/\\\"}\""
fi

if grep -q "^$KEY=" "$WORK/env"; then
    action="updated"
    awk -v k="$KEY" -v l="$line" 'index($0, k"=") == 1 { print l; next } { print }' "$WORK/env.backup" > "$WORK/env"
else
    action="added"
    [ -n "$(tail -c1 "$WORK/env")" ] && echo >> "$WORK/env"
    echo "$line" >> "$WORK/env"
fi

before=$(wc -l < "$WORK/env.backup"); after=$(wc -l < "$WORK/env")
printf 'put %s -o .env.backup\nput %s -o .env\n' "$(q "$WORK/env.backup")" "$(q "$WORK/env")" | lftp_run > /dev/null
echo "$KEY $action in .env (lines: $before -> $after). Previous file saved as .env.backup on the server."
