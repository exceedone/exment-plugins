# Exment Plugin Column Color（色の列）

A column type for a color (`#RRGGBB`). It is also the sample of a plugin of the type **column**, which adds column types (Exment 7.4 or later).

色（`#RRGGBB`）を入れる列の種類を足します。列の種類を足すプラグイン（種類 **column**、Exment 7.4 以降）の見本でもあります。

| | |
|---|---|
| Plugin name | `ExmentColumnColor` |
| Type | `column` |
| Column type | `exment_color` (label: 色 / Color) |
| Needs | Exment 7.4 or later |

## Install / 入れ方
Zip the inside of `ExmentColumnColor` and upload it on the plugins page (Settings: System → Plugins). Then, on the column form of a table, choose "Color" as the column type.

`ExmentColumnColor` の中身を zip にして、プラグインの画面でアップロードします。テーブルの列の設定で、列の種類に「色」を選びます。

- Only `#RRGGBB` can be saved. It is shown in upper case.
- It is saved as text: it can be searched, sorted and given a search index like a text column.
- When the plugin is turned off or removed, the type is no longer offered; the values of its columns stay in the records.

## How it is made / 作り
- `Plugin.php` extends `PluginColumnBase` and gives its types in `columnTypes()`: key, the `CustomItem` class, the label (per language) and the icon.
- `ColorItem.php` extends Exment's text column item (`CustomColumns\Text`): how the value is shown (`_text`) and checked (`setValidates`).
- Keys: lower case letters, digits and `_`, 3–40 characters; not a type of Exment (start them with the name of your plugin, as `exment_color`).
- A label is shown as text and what a column shows is escaped, as for Exment's text columns.
