# Release Notes: 22.0

## Added

- The Extensions page lists the new WPML extension, which adds fields, filters and mutations to query and translate the content of a multilingual site run by WPML, and the new WPML bundle ([#3488](https://github.com/GatoGraphQL/GatoGraphQL/pull/3488))

## Improved

- A license key now belongs to an extension by the product's ID in the Gato Store, not by its name, so renaming a product in the store, or an extension, keeps its license valid ([#3492](https://github.com/GatoGraphQL/GatoGraphQL/pull/3492))
- The license settings list the main plugin first, and then the extensions sorted by the name they show, instead of by their slug ([#3494](https://github.com/GatoGraphQL/GatoGraphQL/pull/3494))

## Fixed

- Commercial plugins ask the Gato Store for their latest version every time WordPress checks for plugin updates (including when you click **Check again**), so WordPress offers a new release right away, instead of up to a day later ([#3485](https://github.com/GatoGraphQL/GatoGraphQL/pull/3485))
- After an update through WP-CLI (such as `wp plugin update` or `wp plugin install --force`), or one that WordPress runs in the background, the plugin and its extensions install the setup data of the new version (such as the persisted queries that an extension ships) on the next request, instead of waiting for someone to open wp-admin ([#3486](https://github.com/GatoGraphQL/GatoGraphQL/pull/3486))
- An entry in an allowlist or denylist (such as the option names of **Settings**, or the meta keys of **Custom Post Meta**) written as a regex that PHP can't read, such as `/^_edit_[/`, no longer makes PHP log a warning every time the plugin checks it; the entry still matches nothing ([#3490](https://github.com/GatoGraphQL/GatoGraphQL/pull/3490))
- Field `Menu.locations` no longer fails when a multilingual plugin (such as WPML) gives a menu location no menu in the current language; it lists the locations that hold the menu, as before ([#3493](https://github.com/GatoGraphQL/GatoGraphQL/pull/3493))
- WordPress no longer logs a notice that the hook `media_buttons_context` is deprecated on the screens with the classic editor, when `WP_DEBUG` is on ([#3495](https://github.com/GatoGraphQL/GatoGraphQL/pull/3495))
- Saving the Settings no longer deletes the stored values that the screen doesn't show, such as the ones of an extension you deactivated, or its license key: they are back when you activate it again ([#3496](https://github.com/GatoGraphQL/GatoGraphQL/pull/3496))
- A request no longer fails when it loads the plugin's cached service container while another request is still writing it, such as right after clearing the cache; and if that file is ever damaged, the plugin builds it again ([#3497](https://github.com/GatoGraphQL/GatoGraphQL/pull/3497))
- The bulk actions to enable and disable modules, on the Modules page, now verify that the user can manage the site's options and that the request comes from that page ([#3499](https://github.com/GatoGraphQL/GatoGraphQL/pull/3499))
