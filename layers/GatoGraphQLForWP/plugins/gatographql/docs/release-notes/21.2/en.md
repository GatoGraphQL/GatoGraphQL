# Release Notes: 21.2

## Fixed

- Commercial plugins ask the Gato Store for their latest version every time WordPress checks for plugin updates (including when you click **Check again**), so WordPress offers a new release right away, instead of up to a day later ([#3485](https://github.com/GatoGraphQL/GatoGraphQL/pull/3485))
- After an update through WP-CLI (such as `wp plugin update` or `wp plugin install --force`), or one that WordPress runs in the background, the plugin and its extensions install the setup data of the new version (such as the persisted queries that an extension ships) on the next request, instead of waiting for someone to open wp-admin ([#3486](https://github.com/GatoGraphQL/GatoGraphQL/pull/3486))
