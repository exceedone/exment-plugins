# Releasing a plugin

Japanese: [ja/releasing.md](ja/releasing.md)

Each plugin is released on its own, when enough changes have been merged into `main`. The plugins do not wait for a release of Exment.

1. **Release commit**: one small commit on `main`, `release: <Name> <version>`. It raises `"version"` in `config.json`, adds the README lines collected in the pull requests, and turns "Unreleased" into the version. It also changes the version in the status table (Plugins) of the top-level [README.md](../README.md), in English and Japanese ("Released: <Name> <version>" and "リリース済み: <Name> <version>"); for a first release, the status becomes "Released". For ExmentPM, also the Version in the table at the top of [project-management/README.md](../project-management/README.md). The download links go to the releases of each plugin and need no change. The CI (`check`, "Versions in the READMEs") fails when a `config.json` changes its version and these lines do not say it; it prints the file and line to change (`node .github/ci/check-readme-versions.js --all` checks every plugin on your PC).
2. **Tag**: `<Name>-v<version>` (for example `ExmentPM-v1.9.0`). The `release` workflow builds the zip that people upload to Exment and attaches it to a GitHub release.
3. **Bundled official plugins** (ExmentPM, ExmentSupportDesk, ExmentGroupware): the workflow also opens a pull request in [exment-plugins-release](https://github.com/exceedone/exment-plugins-release). The release record is signed there automatically, then checked and merged. Exment shows and installs only signed releases. Details: the README of exment-plugins-release.
4. **News**: add the release to What's new on exment.net.

Pull requests never change the version (see [CONTRIBUTING.md](../CONTRIBUTING.md)).

When a release changes the plugin type, or for a new plugin, install it by uploading the zip (Admin settings → Plugins), not by copying files.
