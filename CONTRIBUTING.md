# Contributing to the Exment official plugins

Thank you for helping. Japanese: [CONTRIBUTING.ja.md](CONTRIBUTING.ja.md)

## Issues

- Write issues in English or Japanese. Say which plugin and which version (and the Exment version).
- **Security problems: do not open a public issue.** See [SECURITY.md](SECURITY.md).

## Pull requests

1. Make a branch from `main`: `feature/XXX` or `fix/XXX`.
2. Send the pull request to `main`. It can be merged only after the four CI checks pass (`check (8.2)`, `check (8.3)`, `php-cs-fixer`, `phpstan`). How to run them on your PC: [README.md](README.md#run-the-checks-on-your-pc).
3. Fill in the pull request template.

Rules of this repository:

- **Do not change `"version"` in `config.json`.** The version is raised when the plugin is released ([docs/releasing.md](docs/releasing.md)).
- **Do not add lines under "Unreleased" in the plugin's README.** Write the line (English and Japanese) in the pull request description under the heading `README (for the next batch)`. The lines are added in one batch later, so that pull requests do not conflict. Feature documentation in the README is fine in the pull request itself.
- Add every new language key to both `ja` and `en` (the CI checks it for the bundled official plugins).
- Follow the naming rule for official plugins ([README.md](README.md#naming-rule-for-official-plugins)). Never change `uuid`.
- A new feature that changes screens or menus starts turned off.
- Keep one topic per pull request.
- Do not add lines such as "Generated with ..." or automatic co-author lines for tools to commits or pull requests.

## Code of Conduct

Everyone taking part follows the [Code of Conduct](CODE_OF_CONDUCT.md).

## License

By sending a pull request you agree that your contribution is licensed under the [GPL-3.0](LICENSE).
