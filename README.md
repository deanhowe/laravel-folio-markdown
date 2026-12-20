# Folio Markdown

Route Markdown pages with YAML front matter in a Laravel application.

## Install

```sh
composer config repositories.moof composer https://deanhowe.co.uk/open
composer require deanhowe/moof-folio-markdown:0.0.13
```

## Quick start

Register `Moof\FolioMarkdown\Facades\FolioMarkdown::route(resource_path('views/pages'));` in your application's boot method. Create resources/views/pages/about.md with a view that exists in your app.

```markdown
---
title: About us
view: page
---

# Welcome to our street
```

Visit /about. Use only trusted authors for templates and page directives. Optional syntax highlighting uses Shiki and Node.js.

Based on work by Sam Snelling and Laravel Folio by Taylor Otwell. See LICENSE.md.

## Contribute

Please include a minimal example, the expected behaviour and a regression test. Keep real user data and credentials out of examples. [Contact the maintainer](https://deanhowe.co.uk/#mail).

MIT licence. See the included licence for attribution and terms.
