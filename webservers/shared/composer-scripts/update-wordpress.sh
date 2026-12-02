#!/usr/bin/env bash
################################################################################
# Update the devserver of the current folder (a Lando webserver, eg:
# webservers/gatographql) to the latest WordPress core, plugins and themes,
# and print what changed.
#
# The plugins and themes that Lando mounts from the repo (the Gato plugins,
# read from the webserver's .lando.*.yml) stay out: they have their own
# license updater, and updating one would overwrite the repo's source.
# Commercial plugins and themes update the normal WordPress way, with the
# licence that the setup registers.
#
# Usage: update-wordpress.sh [--skip-plugins=a,b] [--skip-themes=c,d]
#                             [--download-timeout=<seconds>]
#
#   --skip-plugins, --skip-themes: the slugs of more plugins and themes to
#       leave on their current versions, eg: a commercial one whose vendor
#       rejects the devserver's licence, so its download always fails. The
#       summary lists them as left out on purpose, and the exit code ignores
#       them. A webserver passes its own lists from its composer.json.
#   --download-timeout: how long each download may take, in seconds (default
#       900; WordPress gives it 300, too short for a big plugin, eg:
#       WooCommerce, from inside the container). A download that still times
#       out shows under "Still offered an update": run the command again.
#
# Runs on the host, from the webserver's folder (`composer update-wordpress`).
# It starts the devserver if it is down. It exits with 1 when WP-CLI reports a
# failure.
#
# The worktree slots run the main checkout's WordPress core, plugins and
# themes, so run it on the main checkout: every slot picks the new versions
# up on its next `slot.sh start` (or `sync`), which then restores or reseeds
# its DB.
################################################################################

set -euo pipefail
export LC_ALL=C

log() { printf '>>> %s\n' "$*" >&2; }
warn() { printf '⚠️  %s\n' "$*" >&2; }
die() { printf '❌ %s\n' "$*" >&2; exit 1; }

usage() {
    printf 'Usage: %s [--skip-plugins=a,b] [--skip-themes=c,d] [--download-timeout=<seconds>]\n' "$(basename "$0")"
    printf '  --skip-plugins, --skip-themes: the slugs of more plugins and themes to leave on their current versions\n'
    printf '  --download-timeout: how long each download may take, in seconds (default 900)\n'
}

# "a, b,,c" -> "a,b,c"
normalize_list() {
    printf '%s' "$1" | tr ',' '\n' | tr -d ' \t\r' | { grep -vxF '' || true; } | sort -u | paste -sd, -
}

# The union of two comma-separated lists
merge_lists() {
    normalize_list "$1,$2"
}

SKIP_PLUGINS=''
SKIP_THEMES=''
DOWNLOAD_TIMEOUT=900
for arg in "$@"; do
    case "$arg" in
        --skip-plugins=*) SKIP_PLUGINS="$(merge_lists "$SKIP_PLUGINS" "${arg#*=}")" ;;
        --skip-themes=*) SKIP_THEMES="$(merge_lists "$SKIP_THEMES" "${arg#*=}")" ;;
        --download-timeout=*) DOWNLOAD_TIMEOUT="${arg#*=}" ;;
        -h|--help) usage; exit 0 ;;
        *) usage >&2; die "Unknown argument: $arg" ;;
    esac
done

[[ "$DOWNLOAD_TIMEOUT" =~ ^[1-9][0-9]*$ ]] || die "--download-timeout takes a number of seconds, not: $DOWNLOAD_TIMEOUT"

[ -f .lando.yml ] && [ -d wordpress ] || die "Run it from a Lando webserver's folder (one with .lando.yml and wordpress/)"

# The app name, as overridden by .lando.local.yml (eg: in a worktree slot),
# with dashes removed, as Docker Compose does
compose_project() {
    local file name
    for file in .lando.local.yml .lando.yml; do
        [ -f "$file" ] || continue
        name="$(grep -m1 -E '^name:' "$file" | sed -E "s/^name:[[:space:]]*['\"]?([^'\"[:space:]]+).*/\\1/" || true)"
        if [ -n "$name" ]; then
            printf '%s' "$name" | tr -d '_-' | tr '[:upper:]' '[:lower:]'
            return 0
        fi
    done
    die 'No Lando app name found in .lando.local.yml or .lando.yml'
}

is_running() {
    [ -n "$(docker ps -q --filter "name=^$(compose_project)_appserver_1$" --filter status=running 2>/dev/null)" ]
}

# The plugins and themes that the Lando config mounts from the repo, as
# "plugins/<slug>" and "themes/<slug>" (a mount into a plugin's own folder,
# eg: its vendor, does not count)
mounted_extensions() {
    local file
    for file in .lando.base.yml .lando.upstream.yml .lando.yml; do
        [ -f "$file" ] || continue
        { grep -oE ':/app/wordpress/wp-content/(plugins|themes)/[^/[:space:]:]+[[:space:]]*$' "$file" || true; } \
            | sed -E 's|^:/app/wordpress/wp-content/||; s/[[:space:]]*$//'
    done | sort -u
}

excluded() {
    local type="$1"
    mounted_extensions | { grep "^$type/" || true; } | sed "s|^$type/||" | paste -sd, -
}

wp() { lando wp "$@" </dev/null; }

# "<name> <version>" lines, read without loading any plugin or theme
versions_of() {
    wp "$1" list --fields=name,version --format=csv --skip-update-check --skip-plugins --skip-themes 2>/dev/null \
        | tr -d '\r' | { grep -E '^[^,]+,[^,]*$' || true; } | sed 1d | tr ',' ' ' | sort
}

core_version() {
    wp core version --skip-plugins --skip-themes 2>/dev/null | tr -d '\r' | { grep -E '^[0-9]' || true; } | tail -n1
}

# "<name>: <old> -> <new>" for every one whose version changed, or that was added
changes() {
    join -a2 -e '-' -o '0,1.2,2.2' <(printf '%s\n' "$1") <(printf '%s\n' "$2") \
        | awk '$2 != $3 { printf "%s: %s -> %s\n", $1, ($2 == "-" ? "none" : $2), $3 }'
}

if [ -f wordpress/worktree-slot-id.txt ]; then
    warn "This is a worktree slot's webserver: its next \`slot.sh start\` or \`sync\` brings back the main checkout's versions. Update the main checkout's devserver instead."
fi

if ! is_running; then
    if [ -f wordpress/worktree-slot-id.txt ]; then
        die "The devserver is down: start it with \`slot.sh start <wtN> $(basename "$PWD")\`"
    fi
    log 'The devserver is down: starting it'
    composer start-server
fi

PLUGINS_MOUNTED="$(excluded plugins)"
THEMES_MOUNTED="$(excluded themes)"
log "Leaving out the plugins and themes mounted from the repo: ${PLUGINS_MOUNTED:-none} ${THEMES_MOUNTED:+(themes: $THEMES_MOUNTED)}"
if [ -n "$SKIP_PLUGINS$SKIP_THEMES" ]; then
    log "Leaving out on purpose: ${SKIP_PLUGINS:-no plugin} ${SKIP_THEMES:+(themes: $SKIP_THEMES)}"
fi
PLUGINS_EXCLUDED="$(merge_lists "$PLUGINS_MOUNTED" "$SKIP_PLUGINS")"
THEMES_EXCLUDED="$(merge_lists "$THEMES_MOUNTED" "$SKIP_THEMES")"

CORE_BEFORE="$(core_version)"
PLUGINS_BEFORE="$(versions_of plugin)"
THEMES_BEFORE="$(versions_of theme)"
[ -n "$CORE_BEFORE" ] || die 'Could not read the WordPress version through WP-CLI'

# Some commercial updaters register only for a user who can manage the site
# (eg: GenerateBlocks Pro), so WP-CLI acts as an administrator
ADMIN="$(wp user list --role=administrator --field=user_login --orderby=ID --number=1 --skip-plugins --skip-themes 2>/dev/null | tr -d '\r' | tail -n1)"
[ -n "$ADMIN" ] || die 'Found no administrator to run the updates as'
log "Running the updates as user $ADMIN"

# WP-CLI's `update` asks for updates only when WordPress's cached answer
# (12 hours) has expired, so drop it before each step, and every updater
# (wordpress.org's and each commercial plugin's own) answers afresh (the core
# update rebuilds the plugins' one, and not every commercial updater takes
# part in that)
drop_cached_updates() {
    wp eval --user="$ADMIN" "delete_site_transient('update_$1');"
}

# WordPress downloads each package with a 300 s timeout, which a big plugin
# can exceed from inside the container, so the update commands raise it
RAISE_DOWNLOAD_TIMEOUT="WP_CLI::add_wp_hook('http_request_args', function (\$args) { \$args['timeout'] = max((float) \$args['timeout'], $DOWNLOAD_TIMEOUT); return \$args; });"
log "Giving each download up to $DOWNLOAD_TIMEOUT s"

UPDATE_OUTPUT="$(mktemp)"
trap 'rm -f "$UPDATE_OUTPUT"' EXIT

# Run `wp <plugin|theme> update`, keeping its output. WP-CLI skips an update
# that needs a newer PHP or WordPress, or that offers a lower version than the
# installed one, and when it updated nothing else it reports those skips as a
# failure, with exactly "No <type>s updated." (a failure it counted itself
# adds "(N failed)"). That answer then hides any real failure among them, so
# it is settled after the fresh check below: it counts as a failure only if
# an update is still offered
SKIPS_ONLY=''
update_extensions() {
    local type="$1" status=0
    shift
    wp "$type" update "$@" 2>&1 | tee -a "$UPDATE_OUTPUT" || status=$?
    [ "$status" -eq 0 ] && return 0
    if tr -d '\r' <"$UPDATE_OUTPUT" | grep -qxF "Error: No ${type}s updated."; then
        SKIPS_ONLY="$SKIPS_ONLY $type"
        return 0
    fi
    return "$status"
}

# "<type> <name>: <reason>" for every update that WP-CLI skipped
held_back() {
    tr -d '\r' <"$UPDATE_OUTPUT" \
        | { grep -E '^Warning: [^ :]+: (version higher than expected\.|This update requires .*)$' || true; } \
        | sed -E 's/^Warning: //' | sort -u
}

FAILED=''
log 'Updating WordPress core'
drop_cached_updates core
wp core update --user="$ADMIN" --exec="$RAISE_DOWNLOAD_TIMEOUT" || FAILED="$FAILED core"
wp core update-db --user="$ADMIN" || FAILED="$FAILED core-db"

log 'Updating the plugins'
drop_cached_updates plugins
: >"$UPDATE_OUTPUT"
update_extensions plugin --all --user="$ADMIN" --exec="$RAISE_DOWNLOAD_TIMEOUT" ${PLUGINS_EXCLUDED:+--exclude="$PLUGINS_EXCLUDED"} || FAILED="$FAILED plugins"
HELD_BACK_PLUGINS="$(held_back)"

log 'Updating the themes'
drop_cached_updates themes
: >"$UPDATE_OUTPUT"
update_extensions theme --all --user="$ADMIN" --exec="$RAISE_DOWNLOAD_TIMEOUT" ${THEMES_EXCLUDED:+--exclude="$THEMES_EXCLUDED"} || FAILED="$FAILED themes"
HELD_BACK_THEMES="$(held_back)"

CORE_AFTER="$(core_version)"
PLUGINS_AFTER="$(versions_of plugin)"
THEMES_AFTER="$(versions_of theme)"

# A fresh check (`list` drops the cached answer), for whatever an update
# offered and did not install
PENDING_PLUGINS="$(wp plugin list --update=available --user="$ADMIN" --fields=name,version,update_version --format=csv 2>/dev/null | tr -d '\r' | { grep -E '^[^,]+,[^,]*,[^,]*$' || true; } | sed 1d)"
PENDING_THEMES="$(wp theme list --update=available --user="$ADMIN" --fields=name,version,update_version --format=csv 2>/dev/null | tr -d '\r' | { grep -E '^[^,]+,[^,]*,[^,]*$' || true; } | sed 1d)"

printf '\n=== What changed on %s ===\n' "$(basename "$PWD")"
if [ "$CORE_BEFORE" != "$CORE_AFTER" ]; then
    printf 'WordPress: %s -> %s\n' "$CORE_BEFORE" "$CORE_AFTER"
else
    printf 'WordPress: %s (no change)\n' "$CORE_AFTER"
fi
PLUGIN_CHANGES="$(changes "$PLUGINS_BEFORE" "$PLUGINS_AFTER")"
THEME_CHANGES="$(changes "$THEMES_BEFORE" "$THEMES_AFTER")"
printf 'Plugins:\n%s\n' "$(printf '%s\n' "${PLUGIN_CHANGES:-(no change)}" | sed 's/^/  /')"
printf 'Themes:\n%s\n' "$(printf '%s\n' "${THEME_CHANGES:-(no change)}" | sed 's/^/  /')"

PENDING="$( { printf '%s\n' "$PENDING_PLUGINS" | grep -vxF '' | sed 's/^/plugin /'; printf '%s\n' "$PENDING_THEMES" | grep -vxF '' | sed 's/^/theme /'; } || true)"
PENDING="$(printf '%s\n' "$PENDING" | while IFS= read -r line; do
    [ -n "$line" ] || continue
    name="$(printf '%s' "$line" | cut -d' ' -f2- | cut -d, -f1)"
    type="${line%% *}"
    list="$PLUGINS_EXCLUDED"
    [ "$type" = 'theme' ] && list="$THEMES_EXCLUDED"
    printf '%s\n' "$list" | tr ',' '\n' | grep -qxF "$name" && continue
    printf '%s\n' "$line"
done)"
# "<type> <name> <installed>[, offered <version>]" for every one left out on
# purpose
skipped_report() {
    local type="$1" list="$2" versions="$3" pending="$4" name installed offered
    printf '%s\n' "$list" | tr ',' '\n' | { grep -vxF '' || true; } | while IFS= read -r name; do
        installed="$(printf '%s\n' "$versions" | awk -v n="$name" '$1 == n { print $2 }')"
        offered="$(printf '%s\n' "$pending" | awk -F, -v n="$name" '$1 == n { print $3 }')"
        printf '%s %s %s%s\n' "$type" "$name" "${installed:-(not installed)}" "${offered:+, offered $offered}"
    done
}
SKIPPED="$(skipped_report plugin "$SKIP_PLUGINS" "$PLUGINS_AFTER" "$PENDING_PLUGINS"; skipped_report theme "$SKIP_THEMES" "$THEMES_AFTER" "$PENDING_THEMES")"
if [ -n "$SKIPPED" ]; then
    printf 'Left out on purpose, on their current versions (type name installed):\n%s\n' "$(printf '%s\n' "$SKIPPED" | sed 's/^/  /')"
fi
for type in $SKIPS_ONLY; do
    if printf '%s\n' "$PENDING" | grep -q "^$type "; then
        FAILED="$FAILED ${type}s"
    fi
done
HELD_BACK="$( { printf '%s\n' "$HELD_BACK_PLUGINS" | { grep -vxF '' || true; } | sed 's/^/plugin /'; printf '%s\n' "$HELD_BACK_THEMES" | { grep -vxF '' || true; } | sed 's/^/theme /'; } )"
if [ -n "$HELD_BACK" ]; then
    printf 'Held back by WP-CLI, which does not count as a failure (type name: reason):\n%s\n' "$(printf '%s\n' "$HELD_BACK" | sed 's/^/  /')"
fi
if [ -n "$PENDING" ]; then
    printf 'Still offered an update, not installed, eg: as the vendor rejects the licence, or the download timed out, which running the command again can fix (type name,installed,offered):\n%s\n' "$(printf '%s\n' "$PENDING" | sed 's/^/  /')"
fi
if [ -n "$FAILED" ]; then
    warn "WP-CLI reported a failure for:$FAILED (see its output above)"
fi

if [ ! -f wordpress/worktree-slot-id.txt ] && { [ "$CORE_BEFORE" != "$CORE_AFTER" ] || [ -n "$PLUGIN_CHANGES" ] || [ -n "$THEME_CHANGES" ]; }; then
    printf '\nEvery worktree slot picks these versions up on its next `slot.sh start` (or `sync`), which then restores or reseeds its DB.\n'
fi
[ -z "$FAILED" ]
