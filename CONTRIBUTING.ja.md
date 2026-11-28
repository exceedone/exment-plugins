# Exment 公式プラグインへの協力のしかた

協力していただき、ありがとうございます。English: [CONTRIBUTING.md](CONTRIBUTING.md)

## issue

- issue は日本語か英語で書いてください。どのプラグインの、どの版か（と Exment の版）を書いてください。
- **セキュリティの問題は、公開の issue に書かないでください。** [SECURITY.md](SECURITY.md) を見てください。

## Pull Request

1. `main` からブランチを作ります（`feature/XXX` か `fix/XXX`）。
2. Pull Request は `main` に出します。CI の 4 つ（`check (8.2)`・`check (8.3)`・`php-cs-fixer`・`phpstan`）が通らないとマージできません。手元で動かす方法は [README.md](README.md#手元でチェックを動かす) にあります。
3. Pull Request のテンプレートを書きます。

このリポジトリの決まり：

- **`config.json` の `"version"` は変えません。** 版は、プラグインを出すときに上げます（[docs/ja/releasing.md](docs/ja/releasing.md)）。
- **プラグインの README の「未リリース（Unreleased）」に行を足しません。** 足したい行（英語と日本語）は、Pull Request の説明の `README (for the next batch)` の見出しの下に書きます。あとでまとめて足します（Pull Request どうしがぶつからないように）。機能の説明の章を README に書くのは、その Pull Request でかまいません。
- 新しい言語のキーは、`ja` と `en` の両方に足します（同梱の公式プラグインは CI が確かめます）。
- 公式プラグインの名前の決まり（[README.md](README.md#公式プラグインの名前の決まり)）を守ります。`uuid` は変えません。
- 画面やメニューが変わる新しい機能は、はじめは「使わない」にします。
- 1 つの Pull Request には 1 つの話題だけにします。
- コミットや Pull Request に、「Generated with …」の行や、ツールの自動の共同作成者の行を入れません。

## 行動規範

参加する人は、みな [行動規範（Code of Conduct）](CODE_OF_CONDUCT.md) を守ります。

## ライセンス

Pull Request を出すと、その内容は [GPL-3.0](LICENSE) で公開されることに同意したことになります。
