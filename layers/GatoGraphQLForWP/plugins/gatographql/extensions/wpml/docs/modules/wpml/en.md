# WPML

Integration with the <a href="https://wpml.org" target="_blank" rel="nofollow noopener noreferrer">WPML</a> plugin (version 5.0 or above).

The GraphQL schema gets the fields to retrieve multilingual data: the languages, the language and translations of every entity, the translation status tracked by WPML's Translation Management, and the strings of WPML String Translation.

## Types `Root`/`QueryRoot`

Query the languages configured in WPML, and the strings registered in WPML String Translation.

| Field | Description |
| --- | --- |
| `wpmlDefaultLanguage` | Default language on WPML, or `null` if WPML has no languages. |
| `wpmlLanguages` | List of languages on WPML, in the order WPML shows them. Pass `filter: { active: true }` to leave out the hidden languages, and `filter: { translationPaused: false }` to leave out the languages whose translation is paused. |
| `wpmlHomeURL` | URL of the site's homepage in a language (by default, WPML's default language). |
| `wpmlStrings` | Strings registered in WPML String Translation (the site strings, not the strings of a package). |
| `wpmlStringCount` | Number of strings registered in WPML String Translation (the same ones as `wpmlStrings`). |
| `wpmlStringDomains` | Domains (also called contexts) of the registered strings. |

Running this query:

```graphql
{
  wpmlDefaultLanguage {
    code
  }
  wpmlLanguages {
    code
    urlCode
    locale
    name
    nativeName
    englishName
    isEnabled
    isDefault
    isRTL
    hreflang
    flagURL
    homeURL
  }
}
```

...might produce:

```json
{
  "data": {
    "wpmlDefaultLanguage": {
      "code": "en"
    },
    "wpmlLanguages": [
      {
        "code": "en",
        "urlCode": "en",
        "locale": "en_US",
        "name": "English",
        "nativeName": "English",
        "englishName": "English",
        "isEnabled": true,
        "isDefault": true,
        "isRTL": false,
        "hreflang": "en-us",
        "flagURL": "https://mysite.com/wp-content/plugins/sitepress-multilingual-cms/res/flags/en.svg",
        "homeURL": "https://mysite.com/"
      },
      {
        "code": "es",
        "urlCode": "es",
        "locale": "es_ES",
        "name": "Spanish",
        "nativeName": "Español",
        "englishName": "Spanish",
        "isEnabled": true,
        "isDefault": false,
        "isRTL": false,
        "hreflang": "es-es",
        "flagURL": "https://mysite.com/wp-content/plugins/sitepress-multilingual-cms/res/flags/es.svg",
        "homeURL": "https://mysite.com/es/"
      }
    ]
  }
}
```

A language is not enabled when WPML hides it (option **Hidden languages** in WPML's **Languages** settings): only the logged-in users who chose to see the hidden languages can browse it. `wpmlLanguages` never lists the languages that WPML offers but the site doesn't use.

Since WPML 5.4, the admin can pause the translation into a language. WPML then creates no translation jobs or duplicates into it, and its automatic translation skips it. Field `isTranslationPaused` tells whether the translation into the language is paused (before WPML 5.4, it's always `false`).

Field `rootURL` gives the URL under which the language's entries live (eg: `https://mysite.com/es/`). WPML serves the language's front page at that URL too, so it equals `homeURL`.

WPML language codes can contain a hyphen (such as `pt-br` or `zh-hans`), which an enum value can't hold. So the schema gives the codes and locales with "enum string" types (`WPMLLanguageCodeEnumString` and `WPMLLanguageLocaleEnumString`): strings that the inputs validate against WPML's languages.

## Strings

WPML String Translation registers the strings of the site (the site title and tagline, the texts of widgets, the strings that a theme or plugin registers), each with a domain and a name. Field `wpmlStrings` retrieves them, and field `translation` of each `WPMLString` retrieves its translation into a language:

```graphql
{
  wpmlStrings(filter: { domains: ["WP"] }) {
    id
    string
    name
    domain
    gettextContext
    language
    es: translation(language: "es")
    esStatus: translationStatus(language: "es")
  }
}
```

`wpmlStrings` receives the filter inputs `ids`, `strings`, `domains`, `names`, `search` (a substring of the string or its name) and `notTranslatedIn` (the language codes with no translation yet for the string).

`wpmlStrings` returns 10 strings by default, sorted by domain and name. Input `pagination` pages through them (`limit: -1` returns them all), and `wpmlStringCount` counts the strings that a filter matches:

```graphql
{
  wpmlStringCount(filter: { notTranslatedIn: ["es"] })
  wpmlStrings(
    filter: { notTranslatedIn: ["es"] }
    pagination: { limit: 20, offset: 20 }
  ) {
    string
    name
    domain
  }
}
```

The schema has these fields only while the WPML String Translation plugin is active, and the user needs capability `wpml_manage_string_translation`, `manage_translations` or `manage_options`.

### The strings of a user's profile

WPML String Translation registers the fields of a user's profile (first name, last name, nickname, biographical info and display name) as site strings, in domain `Authors`, named `{field}_{userID}` (eg: `description_3` for the biographical info of user 3). It does so when the user's profile is saved, and only for users with a role that its settings mark as translatable.

Field `wpmlProfileStrings` on `User` retrieves them:

```graphql
{
  user(by: { id: 3 }) {
    name
    wpmlProfileStrings {
      id
      name
      string
      es: translation(language: "es")
    }
  }
}
```

Translate them with mutation `wpmlSetLanguageStringTranslations`. For a user whose profile WPML has not registered yet, register the fields with mutation `wpmlRegisterString`.

## Types `Post`, `Page`, `PostTag`, `PostCategory`, `Media` and `Menu`

Query the language of the entity, its translations, and its translation status.

These types implement interface `WPMLTranslatable`. (Type `Media` does only when WPML translates the media, via WPML Media Translation.)

| Field | Description |
| --- | --- |
| `wpmlLanguage` | Language of the entity, or `null` if no language was assigned (eg: WPML was installed later on). |
| `wpmlTranslationLanguageIDs` | Nodes for all the translation languages for the entity, as a JSON object with the language code as key and entity ID as value, or `null` if no language was assigned. It leaves out the translations in a language that WPML no longer has active. |
| `wpmlSourceLanguage` | Language the entity was translated from, or `null` if the entity is the original. |
| `wpmlIsOriginal` | Is the entity the original of its translation group? |
| `wpmlOriginalID` | ID of the original of the entity's translation group (the entity itself, if it is the original). |
| `wpmlTranslationGroupID` | ID of the translation group (WPML's `trid`) shared by the entity and its translations. |
| `wpmlTranslationStatus` | Status of the translation, as WPML's Translation Management tracks it (eg: `COMPLETE`, `NEEDS_UPDATE`, `IN_PROGRESS`, `AUTOMATIC_TRANSLATION_UNSOLVABLE`), or `null` if WPML tracks no status for the entity (eg: it is the original). |
| `wpmlNeedsUpdate` | Did the original change after the entity was translated from it, so its translation needs updating? `null` if WPML tracks no status for the entity. |
| `wpmlIsDuplicate` | Is the entity a duplicate of its original, which WPML keeps in sync with it? Only custom posts can be duplicates. |

Field `wpmlTranslationLanguageIDs` provides the entity IDs for all the translations (i.e. post/page/category/tag/media/menu). It accepts input `filter` with properties:

- `includeSelf`: include the queried entity's ID in the results (`false` by default)
- `includeLanguages` and `excludeLanguages`: filter the included languages
- `excludeDuplicates`: leave out the translations that duplicate the entity

Running this query:

```graphql
{
  posts {
    id
    title
    wpmlLanguage {
      code
    }
    wpmlIsOriginal
    wpmlTranslationGroupID
    wpmlTranslationLanguageIDs
    wpmlTranslationLanguageIDsWithSelf: wpmlTranslationLanguageIDs(filter: { includeSelf: true })

    categories {
      id
      name
      wpmlLanguage {
        code
      }
      wpmlTranslationLanguageIDs
    }
  }

  page(by: { id: 1260 }) {
    id
    title
    wpmlLanguage {
      code
    }
    wpmlSourceLanguage {
      code
    }
    wpmlOriginalID
    wpmlTranslationStatus
    wpmlNeedsUpdate
  }
}
```

...might produce:

```json
{
  "data": {
    "posts": [
      {
        "id": 1668,
        "title": "Some post translated using WPML",
        "wpmlLanguage": {
          "code": "en"
        },
        "wpmlIsOriginal": true,
        "wpmlTranslationGroupID": 41,
        "wpmlTranslationLanguageIDs": {
          "fr": 1670,
          "es": 1672
        },
        "wpmlTranslationLanguageIDsWithSelf": {
          "en": 1668,
          "fr": 1670,
          "es": 1672
        },
        "categories": [
          {
            "id": 61,
            "name": "Category for Testing",
            "wpmlLanguage": {
              "code": "en"
            },
            "wpmlTranslationLanguageIDs": {
              "fr": 63,
              "es": 65
            }
          }
        ]
      }
    ],
    "page": {
      "id": 1260,
      "title": "Página traducida",
      "wpmlLanguage": {
        "code": "es"
      },
      "wpmlSourceLanguage": {
        "code": "en"
      },
      "wpmlOriginalID": 1258,
      "wpmlTranslationStatus": "COMPLETE",
      "wpmlNeedsUpdate": false
    }
  }
}
```

WPML translates a menu as a term of taxonomy `nav_menu`, linked to its translations in a translation group, as any other term. So type `Menu` has the same fields as a category.

## Types `GenericCustomPost`, `GenericTag` and `GenericCategory`

These types implement interface `WPMLMaybeTranslatable`, as WPML may translate the custom post type or taxonomy, or not (as configured in WPML's **Settings**, under **Post Types Translation** and **Taxonomies Translation**).

Besides the fields above, interface `WPMLMaybeTranslatable` has these fields:

| Field | Description |
| --- | --- |
| `wpmlIsTranslatable` | Does WPML translate the entity's custom post type or taxonomy? |
| `wpmlIsDisplayAsTranslated` | Is the entity's type set to **Translatable - use translation if available or fallback to default language**, so WPML shows the entity in the default language where it has no translation? |

When the custom post type or taxonomy is not translatable, the multilingual fields are `null`:

```graphql
{
  customPosts(filter: { customPostTypes: ["some-cpt", "another-cpt"] }) {
    __typename
    ...on GenericCustomPost {
      id
      title
      customPostType
      wpmlIsTranslatable
      wpmlIsDisplayAsTranslated
      wpmlLanguage {
        code
      }
      wpmlTranslationLanguageIDs
    }
  }
}
```

...might produce:

```json
{
  "data": {
    "customPosts": [
      {
        "__typename": "GenericCustomPost",
        "id": 1694,
        "title": "Some CPT translated using WPML",
        "customPostType": "some-cpt",
        "wpmlIsTranslatable": true,
        "wpmlIsDisplayAsTranslated": false,
        "wpmlLanguage": {
          "code": "en"
        },
        "wpmlTranslationLanguageIDs": {
          "fr": 1696,
          "es": 1698
        }
      },
      {
        "__typename": "GenericCustomPost",
        "id": 1701,
        "title": "CPT without support for WPML",
        "customPostType": "another-cpt",
        "wpmlIsTranslatable": false,
        "wpmlIsDisplayAsTranslated": false,
        "wpmlLanguage": null,
        "wpmlTranslationLanguageIDs": null
      }
    ]
  }
}
```

## String packages of a custom post

WPML String Translation registers the texts of some custom posts as packages of strings: a page built with a page builder (such as Elementor), or the Gutenberg blocks of a post. WPML rebuilds the custom post's translation from the translations of its package's strings.

Field `wpmlStringPackages` of the custom posts retrieves the packages, and field `strings` of each package retrieves its strings (with the same fields as `wpmlStrings`, plus `title` and `type`):

```graphql
{
  page(by: { id: 1258 }) {
    wpmlStringPackages {
      id
      kind
      kindSlug
      name
      title
      strings {
        id
        name
        title
        type
        string
        es: translation(language: "es")
        esStatus: translationStatus(language: "es")
      }
    }
  }
}
```

The schema has this field only while the WPML String Translation plugin is active, and it needs the same capabilities as `wpmlStrings`.

## Comments

On the site, WPML shows only the comments on the entries in the current language. The GraphQL schema skips that filter: fields `comments`, `commentCount` and `comment` retrieve the comments on the entries in every language.

## Filter data by language

We can provide the language to filter by when fetching data for:

- Posts
- Pages
- Custom posts
- Categories
- Tags
- Media items
- Menus
- WooCommerce products, product variations, product categories, tags and brands (with WooCommerce Multilingual)
- Events (from Events Manager)

The corresponding fields receive input `wpmlLanguagesBy`, and we can filter by code or locale, by 1 or more than 1 language, or by the default language (`predefined: DEFAULT`). The connections to these entities take it too, such as the `categories` and `tags` of a post, and the `customPosts` of a user or of a taxonomy term.

WPML on its own restricts a query to the language of the request. Passing `wpmlLanguagesBy` lifts that restriction, and retrieves the entities in the requested languages, whatever the language of the request.

For instance, passing `$languageCodes: ["es"]` will fetch data in Spanish:

```graphql
query FilterByLanguage($languageCodes: [String!])
{
  posts(filter: {
    wpmlLanguagesBy: { codes: $languageCodes }
  }) {
    id
    title
  }

  pages(filter: {
    wpmlLanguagesBy: { codes: $languageCodes }
  }) {
    id
    title
  }

  customPosts(filter: {
    customPostTypes: ["some-cpt"]
    wpmlLanguagesBy: { codes: $languageCodes }
  }) {
    id
    title
  }

  postCategories(filter: {
    wpmlLanguagesBy: { codes: $languageCodes }
  }) {
    id
    name
  }

  postTags(filter: {
    wpmlLanguagesBy: { codes: $languageCodes }
  }) {
    id
    name
  }

  categories(
    taxonomy: "some-category"
    filter: { wpmlLanguagesBy: { codes: $languageCodes } }
  ) {
    id
    name
  }

  tags(
    taxonomy: "some-tag"
    filter: { wpmlLanguagesBy: { codes: $languageCodes } }
  ) {
    id
    name
  }

  mediaItems(filter: {
    wpmlLanguagesBy: { codes: $languageCodes }
  }) {
    id
    title
  }
}
```

### Filter by a missing translation

Input `wpmlMissingTranslationIn` returns the entities that have no translation yet into any of the given languages, leaving out the entities in those languages. It takes the same lists as `wpmlLanguagesBy`, and combines with it.

For instance, this query fetches the English posts with no Spanish translation, and the categories with no Spanish or French translation:

```graphql
{
  posts(filter: {
    wpmlLanguagesBy: { codes: ["en"] }
    wpmlMissingTranslationIn: ["es"]
  }) {
    id
    title
  }

  postCategories(filter: {
    wpmlMissingTranslationIn: ["es", "fr"]
  }) {
    id
    name
  }
}
```

### Menus assigned to a theme location

WPML assigns a menu to a theme location once for all its translations: the location shows the menu's translation in the language of the page. `menu(by: { location })` returns the menu that WPML assigned, in the default language.

The `wpmlLocation` member of the `by` input returns the translation of that menu in a language. When you pass several languages, it returns the menu in the first one with a translation:

```graphql
{
  menu(by: {
    wpmlLocation: {
      location: "primary"
      wpmlLanguagesBy: { codes: ["es", "en"] }
    }
  }) {
    id
    name
    wpmlLanguage {
      code
    }
  }
}
```

### WooCommerce and Events Manager

With WooCommerce Multilingual, WooCommerce products, product variations, product categories, tags and brands have the same WPML fields as posts and taxonomy terms (`wpmlLanguage`, `wpmlTranslationLanguageIDs`, `wpmlIsOriginal`, and so on), and their lists take filters `wpmlLanguagesBy` and `wpmlMissingTranslationIn`. WooCommerce Multilingual gives each variation the language of its product.

Events (from Events Manager) have the same fields too, and `events` takes the same filters.

## Fetch a custom post, media item or taxonomy term by slug within a language

WPML lets the entities of different languages share a slug: `/banana/` and `/es/banana/` can be two posts. Fetching by slug then also needs the language, which the `wpmlSlug` member of the `by` input provides, on `customPost`, `post` and `page`:

```graphql
query FetchBySlugWithinLanguage($slug: String!, $languageCodes: [String!])
{
  post(by: {
    wpmlSlug: {
      slug: $slug,
      wpmlLanguagesBy: { codes: $languageCodes }
    }
  }) {
    id
    title
  }
}
```

And on `postTag`, `postCategory`, `tag` and `category`:

```graphql
query FetchTagBySlugWithinLanguage($slug: String!, $languageCodes: [String!])
{
  postTag(by: {
    wpmlSlug: {
      slug: $slug,
      wpmlLanguagesBy: { codes: $languageCodes }
    }
  }) {
    id
    name
  }
}
```

And on `mediaItem`, when WPML translates the media:

```graphql
query FetchMediaItemBySlugWithinLanguage($slug: String!, $languageCodes: [String!])
{
  mediaItem(by: {
    wpmlSlug: {
      slug: $slug,
      wpmlLanguagesBy: { codes: $languageCodes }
    }
  }) {
    id
    title
  }
}
```

And on `woocommerceProduct`, with WooCommerce Multilingual:

```graphql
query FetchProductBySlugWithinLanguage($slug: String!, $languageCodes: [String!])
{
  woocommerceProduct(by: {
    wpmlSlug: {
      slug: $slug,
      wpmlLanguagesBy: { codes: $languageCodes }
    }
  }) {
    __typename
    ...on WooCommerceProduct {
      id
      name
    }
  }
}
```

`wpmlSlug` is one member of the `by` oneof input, and it carries both the slug and the language (as `codes`, `locales` or `predefined`, the same options as when filtering a list). Fetching by `slug` alone (`by: { slug: $slug }`) still works, and returns whichever of the entities sharing the slug WordPress finds first.

## Resolve a URL in any language

Field `_urlToEntity` knows the language of the URL: given `https://mysite.com/es/banana/`, it returns the Spanish post, not the English one with the same slug. For a custom post type archive, it also returns the URL of the archive in every language.

## Mutations

The GraphQL schema has mutations to:

- Set the language of custom posts, tags, categories, media items and menus
- Connect them as translations of each other
- Store the translations of the strings that WPML String Translation registers, and of the strings of the page builders' packages
- Mark a translation as complete
- Duplicate a custom post into other languages, and turn a duplicate into an independent translation

Each mutation has a bulk version, which takes a list of inputs (eg: `wpmlSetCustomPostLanguages` for `wpmlSetCustomPostLanguage`).

### Languages and translation associations

| Mutation | Description |
| --- | --- |
| `wpmlSetCustomPostLanguage` | Set the language of a custom post |
| `wpmlSetTaxonomyTermLanguage` | Set the language of a taxonomy term (tag, category or custom taxonomy) |
| `wpmlSetMediaItemLanguage` | Set the language of a media item |
| `wpmlSetMenuLanguage` | Set the language of a menu |
| `wpmlSaveCustomPostTranslationAssociation` | Connect a set of custom posts as translations of each other |
| `wpmlSaveTaxonomyTermTranslationAssociation` | Connect a set of taxonomy terms as translations of each other |
| `wpmlSaveMediaItemTranslationAssociation` | Connect a set of media items as translations of each other |
| `wpmlSaveMenuTranslationAssociation` | Connect a set of menus as translations of each other |

WPML keeps one entity as the original of a translation group, and the others as its translations. Input `originID` tells which entity is the original, even when it was a translation until then. Without it, the mutation keeps the group's current original, or else picks the entity in the default language.

A translation group always keeps an original. When a mutation takes the original out of its group (by giving it a language that another entity of the group already has, or by connecting it to a different group), another entity of the group becomes the original: the one in the default language, or else the oldest one. When the original changes its language and stays in the group, its translations follow it as their source language.

Connecting entities as translations also takes out of the group the entities that the input leaves out. The user must be able to edit those entities too: otherwise the mutation fails, and changes nothing.

Likewise, changing the language of a group's original custom post or media item (with `wpmlSetCustomPostLanguage` or `wpmlSetMediaItemLanguage`, or with input `wpmlLanguageBy` when updating it) also changes the other entities of its group, so the user must be able to edit them too.

This query sets the language of 3 posts (English, Spanish and French), and then connects them as translations of the English post:

```graphql
mutation {
  wpmlSetCustomPostLanguages(inputs: [
    { id: 1, languageBy: { code: "en" } },
    { id: 2, languageBy: { code: "es" } },
    { id: 3, languageBy: { code: "fr" } }
  ]) {
    status
    errors {
      __typename
      ...on ErrorPayload {
        message
      }
    }
  }
  wpmlSaveCustomPostTranslationAssociation(input: {
    ids: [1, 2, 3]
    originID: 1
  }) {
    status
    errors {
      __typename
      ...on ErrorPayload {
        message
      }
    }
  }
}
```

The mutations that create and update custom posts, tags, categories, media items, menus and WooCommerce products (`createPost`, `updateCategory`, `createMenu`, `woocommerceCreateProduct`, and the others) also take input `wpmlLanguageBy`, to set the language of the entity while creating or updating it:

```graphql
mutation {
  createPost(input: {
    title: "Hola mundo"
    wpmlLanguageBy: { code: "es" }
  }) {
    status
    postID
  }
}
```

### String translations

| Mutation | Description |
| --- | --- |
| `wpmlSetLanguageStringTranslations` | Store the translations of the registered strings into a language |
| `wpmlSetStringPackageTranslations` | Store the translations of the strings of a custom post's package (eg: the Elementor or Gutenberg strings) into a language |
| `wpmlRegisterString` | Register a site string in WPML String Translation, or update its source text |
| `wpmlUnregisterString` | Remove a site string from WPML String Translation, together with its translations |

Input `stringBy` identifies each string in one of 3 ways: by its `id`, by its `domainAndName`, or by the source `string`. The domain, name and string must match exactly, letter case included. When several registered strings hold the source `string`, all of them get the translation, except those already in the language of the translation:

```graphql
mutation {
  wpmlSetLanguageStringTranslations(input: {
    languageBy: { code: "es" }
    entries: [
      { stringBy: { domainAndName: { domain: "WP", name: "Blog Title" } }, translation: "Mi sitio" },
      { stringBy: { string: "Just another WordPress site" }, translation: "Otro sitio con WordPress" }
    ]
  }) {
    status
    errors {
      __typename
      ...on ErrorPayload {
        message
      }
    }
  }
}
```

To translate the strings of a page builder, pass the ID of the original custom post, the package's kind (eg: `Elementor`, `Gutenberg`) and the strings by name. WPML then rebuilds the content of the translated custom post with them:

```graphql
mutation {
  wpmlSetStringPackageTranslations(input: {
    customPostID: 1
    packageKind: "Elementor"
    languageBy: { code: "es" }
    entries: [
      { name: "title-1a2b3c4", translation: "Bienvenidos" }
    ]
  }) {
    status
  }
}
```

Query field `wpmlStringPackages` on the custom post lists its packages and the names of their strings.

`wpmlRegisterString` registers a string under a domain and a name, as WPML's `icl_register_string` does. When the domain already has a string with that name, it updates the string's source text instead. Input `sourceLanguageBy` gives the language of the source text (by default, the language that WPML String Translation assigns to the strings). The payload's `string` field returns the registered string.

For instance, WPML String Translation registers the fields of a user's profile only for users with a translatable role, when their profile is saved. To translate the biographical info of user 3 without saving their profile, register it under the same domain and name that WPML uses, and then translate it:

```graphql
mutation {
  wpmlRegisterString(input: {
    domain: "Authors"
    name: "description_3"
    value: "Writer and photographer"
  }) {
    status
    string {
      id
      name
    }
  }
}
```

`wpmlUnregisterString` takes the string through `stringBy`, the same as `wpmlSetLanguageStringTranslations`, and removes it with its translations.

The custom post must already have a translation into the language, and the user must be able to edit both the custom post and its translation. The mutation needs at least one entry: WPML would otherwise copy the content of the original over the translation.

The schema has these mutations only while the WPML String Translation plugin is active, and the user needs capability `wpml_manage_string_translation`, `manage_translations` or `manage_options`.

When the user can't store unfiltered HTML (capability `unfiltered_html`), the mutations strip the HTML tags from the translations of single-line strings and links, and filter the translations of the other strings through the HTML that WordPress allows in posts.

### Completing and duplicating translations

| Mutation | Description |
| --- | --- |
| `wpmlMarkCustomPostTranslationComplete` | Mark the translation of a custom post as complete, so that WPML no longer shows it as needing an update |
| `wpmlDuplicateCustomPost` | Duplicate a custom post into other languages |
| `wpmlResetCustomPostDuplication` | Turn a custom post that duplicates its original into an independent translation |

`wpmlDuplicateCustomPost` takes the languages to copy the custom post into (each one once), and input `markAsDuplicate` (`true` by default). The copies take the status of the custom post, so copying a published custom post needs the capability to publish custom posts of its type. When it's `true`, WPML keeps the copies in sync with the original, as with the **Duplicate** option in the WP admin. A copy that leaves the translation group, or changes its language, stops being a duplicate, and WPML stops syncing it. Field `customPost` on the payload returns the original, and its field `wpmlTranslationLanguageIDs` returns the IDs of the copies:

```graphql
mutation {
  wpmlDuplicateCustomPost(input: {
    id: 1
    languagesBy: [{ code: "es" }, { code: "fr" }]
    markAsDuplicate: false
  }) {
    status
    customPost {
      wpmlTranslationLanguageIDs
    }
  }
}
```

WPML overwrites a duplicate whenever its original changes, so a duplicate can't keep a translation of its own. `wpmlResetCustomPostDuplication` turns it into an independent translation, as the **Translate independently** button in the WP admin does: WPML stops syncing it with the original, and marks its translation as complete. The custom post stays in the translation group, and field `customPost` on the payload returns it:

```graphql
mutation {
  wpmlResetCustomPostDuplication(input: {
    id: 5
  }) {
    status
    customPost {
      ...on Post {
        id
        wpmlIsDuplicate
      }
    }
  }
}
```

### The entity in the payload

The payload of each mutation returns the entity it changed, so the same request can query it:

| Mutation | Payload field |
| --- | --- |
| `wpmlSetCustomPostLanguage`, `wpmlSaveCustomPostTranslationAssociation`, `wpmlMarkCustomPostTranslationComplete`, `wpmlResetCustomPostDuplication` | `customPost` |
| `wpmlSetMediaItemLanguage`, `wpmlSaveMediaItemTranslationAssociation` | `mediaItem` |
| `wpmlSetTaxonomyTermLanguage`, `wpmlSaveTaxonomyTermTranslationAssociation` | `category` when the term is a category, and `tag` when it is a tag (the other one returns `null`) |

The field returns `null` when the schema doesn't expose the entity's type, such as a WooCommerce product variation, which `CustomPostUnion` doesn't include.

For a translation association, the payload returns the first of the entities in `ids`, and field `wpmlTranslationLanguageIDs` gives the others:

```graphql
mutation {
  wpmlSaveCustomPostTranslationAssociation(input: {
    ids: [1, 2, 3]
  }) {
    status
    customPost {
      ...on Post {
        id
        wpmlTranslationLanguageIDs
      }
    }
  }
}
```

### Errors

Besides the errors that every mutation can return (the user isn't logged in, can't edit the entity, the entity doesn't exist), the WPML mutations return these error payloads:

| Error payload | When |
| --- | --- |
| `LanguageIsNotEnabledErrorPayload` | The language doesn't exist in WPML |
| `LanguageIsDuplicatedErrorPayload` | More than one of the entities to connect as translations has the same language |
| `LanguageIsRepeatedErrorPayload` | A language appears more than once in the input |
| `LanguageIsTheCustomPostLanguageErrorPayload` | The language is the custom post's own |
| `CustomPostTypeIsNotTranslatableErrorPayload`, `TaxonomyIsNotTranslatableErrorPayload` | WPML doesn't translate the entity's custom post type or taxonomy, or the entity has no language |
| `EntityHasNoLanguageErrorPayload` | The media item or menu has no language |
| `OriginIDIsNotAmongIDsErrorPayload` | Input `originID` isn't one of the entities to connect |
| `CustomPostIsNotATranslationErrorPayload` | The custom post to mark as complete is an original, or has no language |
| `CustomPostIsNotADuplicateErrorPayload` | The custom post to make independent isn't a duplicate |
| `CustomPostAlreadyHasTranslationErrorPayload` | The custom post to duplicate already has a translation into the language |
| `CustomPostHasNoTranslationErrorPayload` | The custom post has no translation into the language of the package translations |
| `StringPackageDoesNotExistErrorPayload` | The custom post has no string package of that kind |
| `StringPackageStringDoesNotExistErrorPayload` | The string package has no string with that name |
| `StringDoesNotExistErrorPayload` | WPML String Translation has no such string |
| `StringIsAlreadyInLanguageErrorPayload` | The string is in the language of the translation already |
| `LoggedInUserHasNoManagingStringTranslationsCapabilityErrorPayload` | The user can't manage the string translations |

When WPML refuses a write, and when an input list is empty (`ids`, `entries`), the mutations return a `GenericErrorPayload`.

### WooCommerce Multilingual

When WooCommerce Multilingual is active, setting the language of a product, connecting products as translations, or duplicating a product also syncs the product's translations (prices, stock, attributes and the other fields that WooCommerce Multilingual keeps in sync), as saving the product in the WP admin does.
