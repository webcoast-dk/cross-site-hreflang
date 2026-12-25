# Cross-site hreflang

TYPO3 extension for hreflang links between pages of different sites, e.g. when every language or country has its own site and domain. TYPO3 itself only links the translations of a page within one site.

Editors link the pages, which have the same content in another language. The extension adds the linked pages, in every language of their site in which they are available, to the hreflang links of TYPO3. Translations within a site keep working as before, so both can be combined: e.g. a site with English and French, and a German site on its own domain.

- [Requirements and installation](#requirements-and-installation)
- [For editors](#for-editors)
- [Which links are output](#which-links-are-output)
- [x-default](#x-default)
- [Permissions](#permissions)
- [Tests](#tests)

## Requirements and installation

TYPO3 13.4 or 14.3 with EXT:seo, PHP 8.2 or newer, in Composer mode.

```bash
composer require webcoast/cross-site-hreflang:^1.0
vendor/bin/typo3 extension:setup
```

To use the [site setting](#x-default), add the site set `webcoast/cross-site-hreflang` to the dependencies of your sites (or of your site set).

## For editors

The page properties have a new section "Language versions on other sites (hreflang)" in the "SEO" tab, after the canonical URL:

- **Same page on other sites**: select the pages of other sites, which have the same content in another language. Only default language pages can be selected; their translations are found automatically.
- **Resulting hreflang links**: shows all pages of the group with their languages and URLs, and why a link isn't output (hidden, not translated, conflicting codes etc.). It is updated when the page is saved.

The links work in both directions and can be edited on every page of the group:

- Adding page B to page A also adds page A to page B, removing it removes it on both pages.
- Pages linked through other pages belong to the same group: if A is linked with B and B with C, all three pages get links to each other.
- Pages are never linked automatically, not even the root pages of the sites.
- A copy of a page doesn't belong to the group of the original.
- In a workspace, the changes of both pages are made in the workspace and published together with the workspace.

## Which links are output

For the current page, the extension adds every page of its group, in every language of the page's site, if:

- the page belongs to another site than the current page (the languages of the current site are handled by TYPO3),
- the page is available in that language (not hidden, not restricted by start/end time or access, translated for languages with `fallbackType: strict`),
- the page is a regular page (no link, shortcut, mount point, folder etc.),
- the page has neither "no index" nor a canonical URL set,
- the language has a `hreflang` code (from the site configuration, otherwise from its locale).

Like in TYPO3, a page with "no index" or a canonical URL gets no hreflang links at all.

If a code is used more than once, search engines can't tell which page is meant, so the extension leaves it out: a code of the current site wins, a code used by two other pages is left out for both. A warning is logged, and the backend shows the conflict.

The links of a page change, when a linked page changes, so the page cache of the page is tagged with the linked pages.

## x-default

TYPO3 adds an `x-default` link pointing to the default language of the current site, if the page has more than one language. With several sites, that would point to a different page on every site, so it can be configured with the site setting `crossSiteHreflang.xDefault`:

| Value | Effect |
|---|---|
| `core` (default) | Keep the link of TYPO3 |
| `none` | No `x-default` link |
| Site identifier, e.g. `main` | The page of that site in its default language, if it is part of the group; otherwise no `x-default` link |

```yaml
# config/sites/<site>/settings.yaml
crossSiteHreflang:
  xDefault: none
```

## Permissions

Editors, who are not administrators, need the field `pages:tx_crosssitehreflang_pages` in the allowed exclude fields of their group, and edit access to all pages, whose links change: the page itself and every page added or removed. If one of them is not editable, nothing is changed and the editor gets an error message.

## Tests

```bash
composer install
composer test
```

The functional tests use SQLite and cover the frontend output with four sites (one of them with two languages), the synchronisation of the relations, permissions, workspaces and copies, and the backend field.

## License

GPL-2.0-or-later, see [LICENSE.md](LICENSE.md).
