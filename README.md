# AI Model Check for Magento 2 and Mage-OS

[![CI](https://github.com/angeo-dev/module-ai-model-check/actions/workflows/ci.yml/badge.svg)](https://github.com/angeo-dev/module-ai-model-check/actions/workflows/ci.yml)
[![Packagist Version](https://img.shields.io/packagist/v/angeo/module-ai-model-check)](https://packagist.org/packages/angeo/module-ai-model-check)
[![License: MIT](https://img.shields.io/badge/license-MIT-green)](LICENSE)

This module shows which AI models your store uses, when each one stops, and
what to use now. It is for shops and agencies that have modules with OpenAI,
Claude or Gemini inside: product texts, translations, chat, images.

AI models have an end date, like PHP versions. After that day the provider
answers with an error, and the feature stops. On **14 January 2027** OpenAI
switches off `gpt-4o`, `gpt-4o-mini`, `gpt-4.1` and `gpt-4.1-mini` in its
API. Many Magento modules still have one of these as the default, and
`bin/magento config:show` does not list a default that nobody changed.

![The message in the admin](docs/images/message.png)

## Compatibility

| | |
|---|---|
| Magento Open Source, Adobe Commerce | 2.4.5 to 2.4.9 |
| Mage-OS | Yes |
| PHP | 8.1 to 8.5. CI also runs the tests on 8.6 |
| Luma, Hyvä, headless | Any. The module works only in the admin and on the command line |

Before the first release it ran in a Mage-OS store (main branch, December
2026). On Magento 2.4.5 only the unit tests ran. Not tested: Adobe Commerce.

## Installation

```bash
composer require angeo/module-ai-model-check
bin/magento module:enable Angeo_AiModelCheck
bin/magento setup:upgrade
bin/magento setup:di:compile                # production mode
bin/magento setup:static-content:deploy     # production mode
```

It works without any setting, key or cron job.

## Configuration

### Stores > Configuration > Services > AI Integration > AI Model Check

| Setting | Default | Scope | What it does |
|---|---|---|---|
| Show a Message in the Admin | Yes | Global | Shows the message above on every admin page when a model in use has stopped or stops soon |
| Start Warning (Days Before) | 60 | Global | "Soon" starts this many days before the end. From 1 to 365 |
| Do Not Warn About These Settings | (empty) | Global | One path per line, for example of a provider that you do not use. `acme_ai/openai` also covers everything below it |

The Mage-OS modules for product texts and for translation with AI keep their
settings in the same section.

## Getting started

1. Open **Stores > Configuration > Services > AI Integration > AI Model
   Check**. The table lists every setting that names a model with an end date.
   A store view gets its own line only when it has its own value.

   ![The table](docs/images/config-ai-integration.png)

2. Click the path in the last column and select the model from "Use now".
3. Make one text with the feature and look at the result. A new name is
   [sometimes not enough](#the-feature-fails-with-the-new-model-too).
4. Some modules have the name in their code, where no setting changes it.
   Look there too:

```
$ bin/magento ai-models:check --code

In the settings
+---------------+------------+-----------+---------------+-------------------------+-----------+
| Model         | Stops      | Days left | Use now       | Setting                 | Scope     |
+---------------+------------+-----------+---------------+-------------------------+-----------+
| gpt-3.5-turbo | 2026-10-23 | stopped   | gpt-5.6-terra | acme_texts/openai/model | stores/nl |
| gpt-4o        | 2027-01-14 | 21        | gpt-6-luna    | acme_texts/openai/model | default   |
+---------------+------------+-----------+---------------+-------------------------+-----------+

In the code of modules, where no setting changes it
+-------------+------------+-----------+---------------------+------------+--------------------+
| Model       | Stops      | Days left | Use now             | Module     | File               |
+-------------+------------+-----------+---------------------+------------+--------------------+
| gpt-image-1 | 2026-10-23 | stopped   | gpt-image-2.5-flare | Acme_Texts | Model/Client.php:6 |
+-------------+------------+-----------+---------------------+------------+--------------------+
```

## Where it shows up

- **At the top of the admin**, for users who may open the page of the table
  (role resource *Stores > Settings > Configuration > AI Integration Section*).
- **In the table** under *Services > AI Integration*.
- **On the command line:** `bin/magento ai-models:check`

| Option | |
|---|---|
| `--code` | Also look in the code of third-party modules |
| `--days=30` | "Soon" starts this many days before the end. Default: the setting in the admin |
| `--format=json` | For scripts |
| `--fail-on=stopped` or `--fail-on=soon` | Exit with 1, for CI or a monitoring job. Features that are switched off do not count |

## Troubleshooting

### The feature fails with the new model too

Newer models refuse parameters that older ones accepted. OpenAI's
[guide for GPT-6](https://developers.openai.com/api/docs/guides/latest-model?model=gpt-6-astra)
tells developers to remove `temperature`, `top_p` and `logprobs` when the
model reasons, and `max_tokens` has given way to `max_completion_tokens`. A
module that sends the old parameters needs an update, not only a new name.

### The table does not show a model that I know is there

- The name is in the code of a module: use `--code`.
- The module builds the name from parts, or keeps it in its own database
  table. The check does not look there.
- An outside service selects the model for you.
- Amazon Bedrock names are not in the list.
- Azure OpenAI has its own end dates. A deployment with the plain name
  `gpt-4o` is shown with the date of OpenAI, so check the date in Azure.

### There is a line, but no message

When a switch next to the setting says *Enabled: No*, the status is "Feature
is off" and there is no message. The same goes for the paths in "Do Not Warn
About These Settings".

### The message does not go away

Look at the scope under the path: a store view can have its own value. After
a change in `app/etc/env.php`, run `bin/magento cache:clean config`.

## Where the dates come from

`data/ai-models.json`, from the pages of
[OpenAI](https://developers.openai.com/api/docs/deprecations),
[Anthropic](https://platform.claude.com/docs/en/about-claude/model-deprecations) and
[Google](https://ai.google.dev/gemini-api/docs/deprecations). Most
replacements are the ones that the provider names. Where the provider names
none, or one that has stopped too, the replacement is our own advice, and the
line has `"advice": "own"`.

The module sends nothing to the outside. New dates come with
`composer update angeo/module-ai-model-check`. When the list is more than 90
days old, the module tells you.

A date is wrong or missing?
[Open an issue](https://github.com/angeo-dev/module-ai-model-check/issues) with
a link to the page of the provider.

## Links

- [CHANGELOG](CHANGELOG.md), [SECURITY](SECURITY.md), [LICENSE](LICENSE) (MIT)
- [`ai-model-check` skill](https://github.com/angeo-dev/skills): the same
  check for any project in Claude Code, with an agent that prepares the change
