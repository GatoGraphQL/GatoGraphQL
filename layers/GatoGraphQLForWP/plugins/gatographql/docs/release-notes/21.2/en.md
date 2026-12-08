# Release Notes: 21.2

## Fixed

- After an update through WP-CLI (such as `wp plugin update` or `wp plugin install --force`), or one that WordPress runs in the background, the plugin and its extensions install the setup data of the new version (such as the persisted queries that an extension ships) on the next request, instead of waiting for someone to open wp-admin ([#3486](https://github.com/GatoGraphQL/GatoGraphQL/pull/3486))
