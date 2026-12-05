# Exment Plugin Assets（資産の管理）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

Exment 7.3 の資産パック（資産・資産の申請・棚卸・貸出）の上で動く、資産の管理のアプリです。データは Exment のふつうのテーブルのままなので、項目・ビュー・権限・API はそのまま使えます。

| フォルダ | プラグイン |
|---|---|
| [`ExmentAssets/`](ExmentAssets/) | Exment Plugin Assets（資産の管理） — 内部名 `ExmentAssets`・URL `/admin/plugins/exment_assets` |

- 動く Exment: 7.3.0 以上（PHP 8.2）。config.json の `exment_requires` にも書いてあります。
- 開発中です。いまあるのは、ホーム・貸し出しと返却・資産のページです。棚卸し（QR）と保守の期限は、次の版から入ります。

## 使いはじめる

1. テンプレートの「資産パック」を入れます（管理者。資産パックが無いと、アプリはその案内を出します）。
2. このプラグインを入れて、管理者設定の「機能の管理」で「資産のアプリ」をオンにします（はじめはオフ）。
3. 左のメニューの「資産」のグループの先頭に「資産のアプリ」が出ます。

使える人と、できることは、資産パックのテーブルの権限で決まります（役割グループ「資産管理者」「資産の利用者」）。

## ホーム

- 数字のタイル: 資産の数（廃棄済みを除く）・状態ごと（使用中・在庫・貸出中・修理中）・返す日を過ぎた貸出・返す日が近い貸出（7 日以内）。
- 貸出中の一覧（遅れているものから）と、自分が借りているもの。
- 数字は、その人が見られる行だけで数えます（Exment の権限のまま）。

## 貸し出しと返却

- 貸出中の一覧から、ボタン 1 つで返却します。返却日に今日が入り、資産は「在庫」に戻って「使う人」が空になります（そのあいだに管理者が資産の状態を変えていたら、資産はそのままです）。
- 資産番号か名前で、貸し出せる資産（在庫・使用中）を探して、借りる人・返却予定日（今日から 1 年以内）・備考を入れて貸し出します。貸出のデータができ、資産は「貸出中」・「使う人」は借りる人になります。
- 貸し出し・返却ができるのは、資産と貸出の両方のテーブルにデータを編集する権限がある人だけです。ほかの人には、ボタンが出ません。

## 資産のページ

- 資産の項目・貸出の記録（新しい順）・申請。ここからも貸し出し・返却ができます。「データの画面で開く」で Exment のふつうの画面に行きます。

## 言葉

画面の言葉は、日本語・英語・ドイツ語・スペイン語・韓国語・ベトナム語・中国語（簡体）です。

## Unreleased

- はじめての版（ホーム・貸し出しと返却・資産のページ、機能の管理の行、メニュー）。

## 試す

```
php assets/tools/test-lending.php   # 貸し出しと返却の決まり（Exment なし）
php assets/tools/test-words.php     # 画面の言葉が 7 つの言語にそろっているか
```

---

<a id="english"></a>

## What it is

The asset app on the asset pack of Exment 7.3 (assets, asset requests, stocktakes, lendings). The data stays in ordinary Exment tables, so their columns, views, permissions and API work as usual.

| Folder | Plugin |
|---|---|
| [`ExmentAssets/`](ExmentAssets/) | Exment Plugin Assets — plugin name `ExmentAssets`, URL `/admin/plugins/exment_assets` |

- Needs Exment 7.3.0 or later (PHP 8.2); also in `exment_requires` of config.json.
- In development: the home, lending and returning, and the page of an asset. Stocktakes (QR) and maintenance dates come in a later version.

## Getting started

1. Install the template "Asset pack" (an administrator; without it the app says so).
2. Install this plugin and turn on "Asset app" in Admin setting → Feature management (off at first).
3. "Asset app" appears first in the group "Assets" of the left menu.

Who may use it and what they may do is decided by the permissions of the tables of the asset pack (the role groups "Asset managers" and "Asset users").

## Home

- Tiles: the assets (not disposed), by status (in use, in stock, lent, in repair), late lendings, lendings due within 7 days.
- The open lendings (the late ones first) and what you borrow.
- Only the rows the person may see are counted (Exment's permissions).

## Lending and returning

- Return a lending with one button: today is written as the return date, the asset goes back to "in stock" with no user (if an administrator changed its status meanwhile, the asset is left as it is).
- Find an asset that can be lent (in stock or in use) by its number or name, and lend it with the borrower, the due date (within a year) and a note: a lending is written, the asset becomes "lent" and its user the borrower.
- Only those who may edit the data of both the assets and the lendings can lend and return; the others do not see the buttons.

## The page of an asset

- Its values, its lendings (newest first) and its requests; lend or return it from there too. "Open in the data page" goes to Exment's ordinary page.

## Languages

Japanese, English, German, Spanish, Korean, Vietnamese and Chinese (Simplified).

## Unreleased

- The first version (home, lending and returning, the page of an asset, the row in Feature management, the menu).

## Tests

```
php assets/tools/test-lending.php   # the rules of lending and returning (no Exment)
php assets/tools/test-words.php     # the words of the screens in the 7 languages
```
