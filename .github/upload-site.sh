#!/usr/bin/env bash
# Uploads public/ to the live site over encrypted FTP. Deletes nothing there, and never touches config.php.
set -euo pipefail
: "${FTP_USERNAME:?Add the FTP_USERNAME secret first}" "${LFTP_PASSWORD:?Add the FTP_PASSWORD secret first}"

result=0
lftp --env-password -u "$FTP_USERNAME" "${FTP_HOST:-ftpupload.net}" <<LFTP || result=$?
set cmd:fail-exit yes
set ftp:ssl-force yes
set ftp:ssl-protect-data yes
set ssl:verify-certificate yes
set ssl:ca-file ${CA_FILE:-/etc/ssl/certs/ca-certificates.crt}
set net:timeout 30
set net:max-retries 4
set net:reconnect-interval-base 5
set mirror:parallel-transfer-count 2
set mirror:set-permissions no
# Stops here if this is not the folder the site is in (without the [p], lftp says yes without looking)
glob --exist /htdocs/includes/config.ph[p] || exit 3
# Shared files first, so no page is ahead of what it needs
mirror --reverse --transfer-all --exclude-glob config.php public/lib /htdocs/lib
mirror --reverse --transfer-all --exclude-glob config.php public/includes /htdocs/includes
mirror --reverse --transfer-all public/assets /htdocs/assets
mirror --reverse --transfer-all --exclude ^lib/ --exclude ^includes/ --exclude ^assets/ public /htdocs
LFTP
if [ "$result" = 3 ]; then
  echo "::error::Nothing was uploaded: could not find htdocs/includes/config.php on the server. Check the FTP login."
elif [ "$result" != 0 ]; then
  echo "::error::The upload stopped partway. It is safe to run it again."
fi
[ "$result" = 0 ] && echo "Uploaded."
exit "$result"
