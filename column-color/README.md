# Exment Plugin Column Color（色の列）

A column type for a color (`#RRGGBB`). It is also the sample of a plugin of the type **column**, which adds a column type (Exment 8.0 or later).

色（`#RRGGBB`）を入れる列の種類を足します。列の種類を足すプラグイン（種類 **column**、Exment 8.0 以降）の見本でもあります。

| | |
|---|---|
| Plugin name | `ExmentColumnColor` |
| Type | `column` |
| Column type | `plugin_exment_column_color` (label: the name of the plugin) |
| Needs | Exment 8.0 or later (`exment_requires` of config.json: `>=8.0.0`) |

## Install / 入れ方
1. Zip the inside of `ExmentColumnColor` and upload it on the plugins page (Settings: System → Plugins).
2. Turn on "Column types (plugins)" in Feature management (off at first).
3. On the column page of a table, choose "Exment Plugin Column Color" as the column type.

1. `ExmentColumnColor` の中身を zip にして、プラグインの画面でアップロードします。
2. 機能の管理で「列の種類（プラグイン）」を使うようにします（最初は使わない）。
3. テーブルの列の設定で、列の種類に「Exment Plugin Column Color（色の列）」を選びます。

- Only `#RRGGBB` can be saved. It is shown in upper case, with a swatch in the list and on the page of a record.
- It is saved as text: it is searched, sorted, imported and exported like a one-line text column.
- When the plugin is turned off or removed, the type is no longer offered; the values of its columns stay in the records. While "Column types (plugins)" is off, the columns already made keep working, and no new column of the type can be made.
- Exment 7.3 does not have the type **column**: the plugin is not for 7.3.

- 保存できるのは `#RRGGBB` だけです。大文字で、一覧とデータの画面では色の見本と一緒に出ます。
- 文字として保存します。1 行テキストの列と同じように、検索・並べかえ・インポート・エクスポートができます。
- プラグインを止めたり消したりすると、列の種類には出なくなります。列の値はレコードに残ります。「列の種類（プラグイン）」がオフのあいだも、作った列はそのまま使えます（新しくは作れません）。
- Exment 7.3 には種類 **column** がないので、7.3 では使えません。

## How it is made / 作り
- The class `Plugin` (`Plugin.php`) is the column item itself: it extends `PluginColumnBase` (a one-line text of Exment) and overrides what it needs.
  - `ICON`: the icon of the type on the column page (a Font Awesome class).
  - `setAdminOptions()`: the field of the form (a hint `#RRGGBB` and the same rule in the browser).
  - `setValidates()`: the rule of a value when it is saved.
  - `_text()` / `_html()`: what the list and the page of a record show. Escape what you show, as Exment's text columns do.
- Exment names the type after the plugin: `plugin_` and the plugin name in snake case. One plugin adds one column type.
- `config.json`: `"plugin_type": "column"` and `"exment_requires": ">=8.0.0"`.

- クラス `Plugin`（`Plugin.php`）が列そのものです。`PluginColumnBase`（Exment の 1 行テキスト）を継承し、必要なところだけ上書きします。
  - `ICON`：列の設定の画面での種類のアイコン（Font Awesome のクラス）。
  - `setAdminOptions()`：入力欄（`#RRGGBB` の見本と、ブラウザーでの同じ決まり）。
  - `setValidates()`：保存のときの値の決まり。
  - `_text()` / `_html()`：一覧とデータの画面に出すもの。出すものは、Exment の文字の列と同じようにエスケープします。
- 列の種類の名前は Exment が決めます：`plugin_` ＋ プラグイン名のスネークケース。1 つのプラグインで 1 つの列の種類です。
- `config.json`：`"plugin_type": "column"` と `"exment_requires": ">=8.0.0"`。

## Checks / 確かめ
`php column-color/tools/test-column-color.php` (from the CI's Exment in `.github/ci/vendor`).
