#!/usr/bin/env bash
# Static QA for dp-judge-role-sync (no WordPress bootstrap required).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PLUGIN="$ROOT/plugin.php"
FAIL=0

pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; FAIL=1; }

echo "=== DP Judge Role Sync QA ==="
echo "Plugin: $PLUGIN"
echo

php -l "$PLUGIN" >/dev/null && pass 'PHP syntax' || fail 'PHP syntax'

rg -q "Plugin Name: DP Judge Role Sync" "$PLUGIN" && pass 'Plugin header present' || fail 'Plugin header'
rg -q "entry_judge" "$PLUGIN" && pass 'Targets entry_judge role' || fail 'entry_judge role'
rg -q "set_user_role" "$PLUGIN" && pass 'Hooks set_user_role' || fail 'set_user_role hook'
rg -q "add_user_role" "$PLUGIN" && pass 'Hooks add_user_role' || fail 'add_user_role hook'
rg -q "activation_status" "$PLUGIN" && pass 'Sets activation_status' || fail 'activation_status'
rg -q "assigned_categories" "$PLUGIN" && pass 'Sets assigned_categories default' || fail 'assigned_categories'
rg -q "dp_judge_role_sync_category_ids" "$PLUGIN" && pass 'Category filter exposed' || fail 'category filter'
rg -q "ABSPATH" "$PLUGIN" && pass 'ABSPATH guard' || fail 'ABSPATH guard'

# Should not ship debug calls
if rg -q '\b(var_dump|print_r|die\()' "$PLUGIN"; then
  fail 'Debug statements found'
else
  pass 'No debug statements'
fi

# WordPress plugin zip layout: folder/plugin.php
if [[ -f "$ROOT/README.md" ]]; then
  pass 'README present'
else
  fail 'README missing'
fi

echo
if [[ "$FAIL" -eq 0 ]]; then
  echo 'All static checks passed.'
  exit 0
fi

echo 'Some checks failed.'
exit 1
