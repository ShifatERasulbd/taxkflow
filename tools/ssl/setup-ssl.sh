#!/usr/bin/env bash
# Free Let's Encrypt certificate for the live site, renewed automatically. For cPanel shared hosting (no root needed).
#
#   bash setup-ssl.sh                     run it ON THE SERVER (cPanel > Terminal, or SSH)
#   bash setup-ssl.sh other.example.com   another domain of the same cPanel account
#
# Safe to run again: a certificate that is still fresh is kept, and the .htaccess block is replaced, not repeated.
# Certbot needs root, so this uses acme.sh, which does the same job and installs the certificate through cPanel.
set -uo pipefail

DOMAIN="${1:-task.arbellagroup.com}"
ACME_VERSION=3.1.8
ACME_HOME="$HOME/.acme.sh"
ACME="$ACME_HOME/acme.sh"
STAMP="$(date +%Y%m%d-%H%M%S)"
MARK_START='# BEGIN ssl-setup'
MARK_END='# END ssl-setup'

say()  { printf '\n==> %s\n' "$*"; }
fail() { printf '\nERROR: %s\n' "$*" >&2; exit 1; }

[[ "$DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]] || fail "Not a domain name: $DOMAIN"
[ "$(id -u)" != 0 ] || fail "Run this as the cPanel user, not as root."
for tool in uapi curl tar crontab; do
    command -v "$tool" >/dev/null || fail "'$tool' was not found. Run this on the cPanel server, not on your own computer."
done

say "Finding the folder $DOMAIN is served from"
DOCROOT="$(uapi DomainInfo single_domain_data domain="$DOMAIN" | sed -n 's/^ *documentroot: *//p' | head -n 1 | tr -d "\"'\r")"
[ -n "$DOCROOT" ] && [ -d "$DOCROOT" ] || fail "cPanel doesn't list $DOMAIN in this account."
HTACCESS="$DOCROOT/.htaccess"
HTACCESS_BACKUP="$HOME/htaccess-backup-$STAMP.txt"
echo "$DOCROOT"
[ ! -f "$HTACCESS" ] || cp -p "$HTACCESS" "$HTACCESS_BACKUP" || fail "Could not back up $HTACCESS"

# Puts our block (rules on stdin) at the top of .htaccess, in place of an earlier one
write_block() {
    local rules rest=''
    rules="$(cat)"
    [ ! -f "$HTACCESS" ] || rest="$(sed "/^$MARK_START/,/^$MARK_END/d" "$HTACCESS")"
    printf '%s\n%s\n%s\n%s\n' "$MARK_START" "$rules" "$MARK_END" "$rest" > "$HTACCESS.new" && chmod 644 "$HTACCESS.new" && mv "$HTACCESS.new" "$HTACCESS"
}
restore_htaccess() {
    if [ -f "$HTACCESS_BACKUP" ]; then cp -p "$HTACCESS_BACKUP" "$HTACCESS"; else rm -f "$HTACCESS"; fi
}

# Let's Encrypt proves the domain is ours by reading a file from this folder over http
challenge_readable() {
    local dir="$DOCROOT/.well-known/acme-challenge" name="probe-$STAMP" got
    mkdir -p "$dir" && echo "$name" > "$dir/$name" || return 1
    got="$(curl -sSL -m 20 "http://$DOMAIN/.well-known/acme-challenge/$name")"
    rm -f "$dir/$name"
    [ "$got" = "$name" ]
}

say "Checking that Let's Encrypt can read its check file"
if ! challenge_readable; then
    echo "The site's rewrite rules hide it, adding an exception"
    write_block <<'RULES'
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^\.well-known/ - [L]
</IfModule>
RULES
    if ! challenge_readable; then
        restore_htaccess
        fail "http://$DOMAIN/.well-known/acme-challenge/ still can't be read. .htaccess was put back as it was."
    fi
fi
echo "OK"

CRON_BACKUP="$HOME/crontab-backup-$STAMP.txt"
crontab -l > "$CRON_BACKUP" 2>/dev/null || true

if [ ! -f "$ACME" ]; then
    say "Installing acme.sh $ACME_VERSION"
    TMP="$(mktemp -d)" || fail "No temporary folder."
    curl -fsSL -m 120 -o "$TMP/acme.tar.gz" "https://github.com/acmesh-official/acme.sh/archive/refs/tags/$ACME_VERSION.tar.gz" \
        && tar -xzf "$TMP/acme.tar.gz" -C "$TMP" \
        && (cd "$TMP/acme.sh-$ACME_VERSION" && sh ./acme.sh --install --home "$ACME_HOME" --no-profile) \
        || fail "acme.sh could not be installed."
fi

say "Getting the certificate"
# RSA 2048: accepted by every cPanel version. Exit code 2 = the current one isn't due for renewal yet.
sh "$ACME" --home "$ACME_HOME" --issue --server letsencrypt --keylength 2048 -d "$DOMAIN" -w "$DOCROOT"
code=$?
[ "$code" = 0 ] || [ "$code" = 2 ] || fail "Let's Encrypt didn't give a certificate (see above). The site is unchanged."

say "Installing it in cPanel"
# acme.sh remembers this step and repeats it after every renewal
sh "$ACME" --home "$ACME_HOME" --deploy -d "$DOMAIN" --deploy-hook cpanel_uapi || fail "cPanel didn't accept the certificate (see above)."

say "Checking the automatic renewal"
crontab -l 2>/dev/null | grep -qF 'acme.sh --cron' || sh "$ACME" --home "$ACME_HOME" --install-cronjob
# Cron looks for programs in fewer folders than a terminal does
if ! env -i HOME="$HOME" PATH=/usr/bin:/bin /bin/sh -c 'command -v uapi' >/dev/null; then
    UAPI_DIR="$(dirname "$(command -v uapi)")"
    crontab -l | sed "/acme\.sh --cron/{/PATH=/!s#^\(\([^ ]* \)\{5\}\)#\1PATH=$UAPI_DIR:/usr/bin:/bin #;}" | crontab -
fi
crontab -l 2>/dev/null | grep -F 'acme.sh --cron' || fail "No renewal job. Add one in cPanel > Cron Jobs, once a day: sh $ACME --cron --home $ACME_HOME"
# Every job that was there before must still be there
while IFS= read -r line; do
    [ -z "$line" ] || [[ "$line" == *'acme.sh --cron'* ]] || crontab -l | grep -qxF -- "$line" \
        || fail "An earlier cron job is missing: $line   Your old list is in $CRON_BACKUP"
done < "$CRON_BACKUP"

say "Checking https://$DOMAIN"
https_works() { curl -fsS -m 20 -o /dev/null "https://$DOMAIN/login"; }
for _ in 1 2 3 4 5 6 7 8 9; do https_works 2>/dev/null && break; sleep "${SSL_WAIT:-10}"; done
https_works || fail "The certificate is installed but https doesn't answer properly yet. Wait a few minutes and run this again. http still works."
echo "OK"

say "Sending http visitors to https"
write_block <<RULES
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^\.well-known/ - [L]
    RewriteCond %{HTTP_HOST} ^${DOMAIN//./\\.}\$ [NC]
    RewriteCond %{HTTPS} !=on
    RewriteCond %{HTTP:X-Forwarded-Proto} !=https
    RewriteRule ^ https://$DOMAIN%{REQUEST_URI} [L,R=301]
</IfModule>
RULES
target="$(curl -s -m 20 -o /dev/null -w '%{redirect_url}' "http://$DOMAIN/login")"
if ! https_works || [ "$target" != "https://$DOMAIN/login" ]; then
    restore_htaccess
    fail "The redirect didn't work, so .htaccess was put back. The certificate itself is fine: https://$DOMAIN"
fi

say "Done: https://$DOMAIN has a certificate that renews itself"
cat <<DONE
Now set these in the site's .env, and delete bootstrap/cache/config.php if it exists:
    APP_URL=https://$DOMAIN
    SESSION_SECURE_COOKIE=true
Backups: $CRON_BACKUP
         $HTACCESS_BACKUP
See the renewal date any time with: sh $ACME --home $ACME_HOME --list
DONE
