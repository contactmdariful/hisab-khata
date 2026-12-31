# সার্ভারে চলে। রিপো পাবলিক, তাই কোনো path বা ইউজারনেম ছাপা হয় না।
set -eu
D=hisabkhata.site
dir=""
if command -v uapi >/dev/null 2>&1; then
  dir=$(uapi --output=json DomainInfo single_domain_data domain=$D 2>/dev/null | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["result"]["data"]["documentroot"] ?? "";' || true)
fi
if [ -z "$dir" ]; then
  for c in "$HOME/domains/$D/public_html" "$HOME/$D" "$HOME/public_html/$D" "$HOME/web/$D/public_html" "/var/www/$D/public_html" "/var/www/$D"; do
    if [ -d "$c" ]; then dir="$c"; break; fi
  done
fi
[ -n "$dir" ] && [ -d "$dir" ] || { echo NO_DOCROOT >&2; exit 3; }
php -r 'exit(PHP_VERSION_ID>=80000 && extension_loaded("pdo_mysql") && extension_loaded("openssl") ? 0 : 1);' || { echo PHP_UNSUITABLE >&2; exit 4; }
# অন্য কিছু থাকলে আগে ব্যাকআপ
if [ ! -f "$dir/.hisabkhata" ] && [ -n "$(ls -A "$dir")" ]; then
  tar czf "$HOME/hisabkhata-backup-$(date +%Y%m%d%H%M%S).tar.gz" -C "$dir" .
  for f in index.html index.htm default.html; do [ -f "$dir/$f" ] && mv "$dir/$f" "$dir/$f.bak"; done
  [ -f "$dir/.htaccess" ] && sed -n '/BEGIN cPanel-generated php/,/END cPanel-generated php/p' "$dir/.htaccess" > "$HOME/.hk-php-handler"
fi
printf '%s\n' "$dir"
