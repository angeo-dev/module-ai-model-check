# Security Policy

Report security problems to **info@angeo.dev** with the subject
`[security] module-ai-model-check`, not in a public issue. The aim is to
answer within 72 hours.

## What the module reads

- The settings of the store, for all websites and store views. A value is
  used only when it is a model name from `data/ai-models.json`. All other
  values, API keys and passwords included, are never shown, stored or logged.
- With `--code`: the PHP and XML files of enabled modules that are not part
  of Magento. They are read as text and never run.

## What the module stores

The list of findings (model name, path of the setting, scope, date) in the
configuration cache, for one hour. No database table.

## Requests to the outside

None. The end dates are in the module. New dates come with
`composer update`.

## Access

The table and the message are shown to admin users with the permission
*Stores > Settings > Configuration > AI Integration Section*
(`Magento_Backend::ai_integration`).
