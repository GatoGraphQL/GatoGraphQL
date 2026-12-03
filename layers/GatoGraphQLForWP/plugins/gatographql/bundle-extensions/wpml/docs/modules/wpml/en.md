# WPML

Integration with the <a href="https://wpml.org" target="_blank" rel="nofollow noopener noreferrer">WPML</a> plugin.

---

When WPML is installed in the WordPress site, fields get an extra argument `wpmlLanguagesBy`, to fetch data for some specific language only, whatever the language of the request:

```graphql
{
  posts(
    filter: {
      wpmlLanguagesBy: {
        codes: ["en"]
      }
    }
  ) {
    title
    wpmlLanguage {
      code
    }
    wpmlTranslationLanguageIDs
  }

  pages(
    filter: {
      wpmlLanguagesBy: {
        locales: ["en_US"]
      }
    }
  ) {
    title
    wpmlLanguage {
      locale
    }
    wpmlTranslationStatus
  }

  customPosts(
    filter: {
      wpmlLanguagesBy: {
        predefined: DEFAULT
      }
      customPostTypes: "some-cpt"
    }
  ) {
    title
    wpmlLanguage {
      code
    }
  }
}
```

Mutations set the language of custom posts, taxonomy terms, media items and menus, connect them as translations of each other, store the translations of the strings of WPML String Translation and of the page builders' packages, mark translations as complete, and duplicate custom posts into other languages.

<!-- ## List of bundled extensions

- [WPML](../../../../../extensions/wpml/docs/modules/wpml/en.md) -->
