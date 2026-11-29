# プラグインの出し方

English: [../releasing.md](../releasing.md)

プラグインは 1 つずつ、`main` に直しがたまったときに出します。Exment 本体のリリースは待ちません。

1. **リリースのコミット**：`main` に小さなコミット `release: <名前> <版>` を 1 つ。`config.json` の `"version"` を上げ、Pull Request に書いてあった README の行を足し、「未リリース」を版の番号にします。いちばん上の [README.md](../../README.md) の「プラグイン」の表の状態の版も、日本語と英語の両方で直します（「リリース済み: <名前> <版>」と「Released: <Name> <version>」）。はじめてのリリースでは、状態を「リリース済み」にします。ExmentPM のときは、[project-management/README.md](../../project-management/README.md) のいちばん上の表の Version も直します。ダウンロードのリンクはプラグインごとのリリースの一覧なので、直す必要はありません。`config.json` の版が変わったのに、これらの行がその版でないと、CI（`check` の「Versions in the READMEs」）が失敗し、直すファイルと行を出します（手元では `node .github/ci/check-readme-versions.js --all` ですべてのプラグインを見られます）。
2. **タグ**：`<名前>-v<版>`（例：`ExmentPM-v1.9.0`）。`release` のワークフローが、Exment にアップロードする zip を作り、GitHub のリリースに付けます。
3. **同梱の公式プラグイン**（ExmentPM・ExmentSupportDesk・ExmentGroupware）：ワークフローが [exment-plugins-release](https://github.com/exceedone/exment-plugins-release) に Pull Request も出します。版の情報はそこで自動で署名され、確かめてからマージします。Exment は署名のある版だけを出し、入れます。くわしくは exment-plugins-release の README。
4. **お知らせ**：exment.net の What's new に足します。

Pull Request では版を変えません（[CONTRIBUTING.ja.md](../../CONTRIBUTING.ja.md)）。

プラグインの種類が変わる版や、新しいプラグインは、ファイルの置きかえでなく、zip のアップロード（管理者設定 → プラグイン）で入れてください。
