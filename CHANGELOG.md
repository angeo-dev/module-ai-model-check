# Changelog

All notable changes to `angeo/module-ai-model-check` are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).
Versioning follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-26

First release.

### Added

- A table with every setting that names an AI model with an end date, for
  all websites and store views: when the model stops, how many days are left
  and what to use now. *Stores > Configuration > Services > AI Integration*
- A message at the top of the admin when a model has stopped or stops within
  60 days. The number of days can be changed, and single settings can be
  left out.
- `bin/magento ai-models:check`, with `--code` to look in the code of
  third-party modules, `--format=json`, and `--fail-on` for CI.
- End dates of 161 model names from OpenAI, Anthropic and Google, checked on
  24 December 2026.
