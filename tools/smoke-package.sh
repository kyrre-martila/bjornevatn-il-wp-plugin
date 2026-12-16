#!/usr/bin/env bash
set -euo pipefail
WP_PATH=${WP_PATH:-/tmp/bil-wordpress}
base_wp() { php /tmp/bil-wp-cli.phar --allow-root --path="$WP_PATH" "$@"; }
# Create/drop only our own disposable database, never reset an existing installation.
package_db="bil_package_${RANDOM}_${RANDOM}"
package_path=$(mktemp -d /tmp/bil-package-XXXXXX)
base_wp db query "CREATE DATABASE $package_db"
cleanup() { base_wp db query "DROP DATABASE $package_db"; rm -rf "$package_path"; }
trap cleanup EXIT
WP_PATH="$package_path" WP_DB_NAME="$package_db" bash tools/setup-wp.sh
wp() { php /tmp/bil-wp-cli.phar --allow-root --path="$package_path" "$@"; }
version=$(sed -n "s/^ \* Version: //p" bjornevatn-il-wp-plugin.php)
wp plugin install "$(pwd)/dist/bjornevatn-il-wp-plugin-$version.zip" --activate
wp eval 'if (!BIL_WP_Installer::ready()) { throw new Exception("Packaged installation is not ready"); } if (!post_type_exists("bil_team") || !post_type_exists("bil_match")) { throw new Exception("Football post types missing"); } if (!post_type_exists("bil_sponsor") || !taxonomy_exists("bil_position") || !term_exists("chairperson", "bil_position") || !term_exists("generalsponsor", "bil_sponsor_level")) { throw new Exception("Sponsor or position defaults missing"); } if (!BIL_WP_Entitlements::schema_valid()) { throw new Exception("Entitlement table missing or invalid"); } if (function_exists("kampimporter_hent")) { throw new Exception("Legacy importer loaded"); } echo "Packaged plugin active without WooCommerce; schema ready.\n";'
schema_before=$(wp option get bil_schema_version)
wp plugin deactivate bjornevatn-il-wp-plugin
schema_after=$(wp option get bil_schema_version)
if [[ "$schema_before" != "$schema_after" ]]; then
    echo "Deactivation changed schema state: $schema_before -> $schema_after" >&2
    exit 1
fi
