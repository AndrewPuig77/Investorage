#!/usr/bin/env bash
# Opens every page of a running copy of the site and looks for errors: bash tests/pages.sh http://127.0.0.1:8080
set -uo pipefail
site=$1; jar=$(mktemp); page=$(mktemp); failed=0
trap 'rm -f "$jar" "$page"' EXIT

open() {   # address, then where it should end up (the same page unless given)
  local result code end
  result=$(curl -sSL --max-time 30 -b "$jar" -c "$jar" -o "$page" -w '%{http_code} %{url_effective}' "$site/$1")
  code=${result%% *}; end=${result#* }
  if [ "$code" != 200 ] || [[ "$end" != *"/${2:-${1%%\?*}}"* ]] || ! grep -q '</html>' "$page" \
     || grep -qE '(Fatal error|Parse error|Warning|Notice|Deprecated)(</b>)?:|Uncaught ' "$page"; then
    echo "FAIL $1 ($code, $end)"; grep -m3 -E 'error|Warning|Notice|Deprecated|Uncaught' "$page" | cut -c1-300; failed=1
  else
    echo "ok   $1"
  fi
}

curl -s --retry 20 --retry-delay 1 --retry-connrefused -o /dev/null "$site/index.php"
for p in index.php logIn.php logInSignUp.php forgot.php help.php; do open "$p"; done
open activeHome.php logIn.php   # signed out: sent to log in
open actions/createDemoAccount.php activeHome.php
for p in activeHome.php searchInventory.php 'searchInventory.php?stock=low' warehouseMap.php editMap.php orderManagement.php newOrder.php \
         labels.php 'labels.php?sku[]=SKU001' exportWarehouseView.php warehouseExport.php stockImport.php stockCounts.php batches.php 'batches.php?show=expired' 'batches.php?find=KIT' contacts.php 'contacts.php?kind=customer' contact.php connections.php account.php backup.php team.php inventoryReport.php \
         'inventoryReport.php?filter=all' 'item.php?sku=SKU003' work.php putAway.php activity.php returns.php regular.php week.php 'find.php?q=desk' \
         'warehouseMap.php?show=empty' 'warehouseMap.php?show=busy' 'newOrder.php?add%5BSKU003%5D=5'; do open "$p"; done
open orderImport.php newOrder.php
exit $failed
