#!/usr/bin/env bash
set -euo pipefail

repo_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php "$repo_dir/scripts/build-ocmod.php" "${1:-}"
