# Exment Plugin Assets（資産の管理）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

Exment 7.3 の資産パック（資産・資産の申請・棚卸・貸出）の上で動く、資産の管理のアプリです。データは Exment のふつうのテーブルのままなので、項目・ビュー・権限・API はそのまま使えます。

| フォルダ | プラグイン |
|---|---|
| [`ExmentAssets/`](ExmentAssets/) | Exment Plugin Assets（資産の管理） — 内部名 `ExmentAssets`・URL `/admin/plugins/exment_assets` |

- 動く Exment: 7.3.0 以上（PHP 8.2 以上）。config.json の `exment_requires` にも書いてあります。
- 開発中です（まだ公開していません）。

<!-- photo: assets-home-ja.png : ホーム（数字のタイル・貸出中・保守の期限） -->

## 入れ方（管理者）

1. テンプレートの「資産パック」を入れます。資産を扱う人を、資産パックの役割グループ「資産管理者」「資産の利用者」に入れます。
2. [GitHub の Releases](https://github.com/exceedone/exment-plugins/releases?q=ExmentAssets&expanded=true) から `ExmentAssets-<版>.zip` をダウンロードして、**管理者設定 → プラグイン** でアップロードします。ファイルを直接コピーするのではなく、zip をアップロードしてください。
3. 「機能の管理」で「資産のアプリ（資産の管理）」をオンにします（はじめはオフ）。左のメニューの「資産」のグループの先頭に「資産のアプリ」が出ます。
4. 「資産のアプリ」を開きます。「このアプリを使う権限」の欄が出たら、「これらの役割グループに権限を付ける」を押します。押すまで、管理者でない人はアプリを開けません。付けた権限は、あとで役割グループの画面で変えられます。
5. 保守の期限も使うときは、ホームの「『次の保守の日』の列を足す」を押します。

## 使い方

1. **貸し出す**：「貸し出し・返却」で資産番号か名前を探し、借りる人と返却予定日を入れて「貸し出す」を押します。
2. **返す**：貸出中の一覧の「返却する」を押します。
3. **棚卸しをする**：「棚卸し」で棚卸名と実施日を入れて始め、資産番号を入れるか QR ラベルを読んで「記録する」を押します。最後に、残りを「見つからない」にします。
4. **ラベルを貼る**：「QR ラベル」で資産を絞って「印刷する」を押します。
5. **直す・書き出す**：資産の登録や変更、CSV や Excel への書き出しは、Exment のいつもの画面でします。


使える人と、できることは、資産パックのテーブルの権限で決まります（役割グループ「資産管理者」「資産の利用者」）。

## ホーム

- 数字のタイル: 資産の数（廃棄済みを除く）・状態ごと（使用中・在庫・貸出中・修理中）・返す日を過ぎた貸出・返す日が近い貸出（7 日以内）。
- 貸出中の一覧（遅れているものから）と、自分が借りているもの。
- 数字は、その人が見られる行だけで数えます（Exment の権限のまま）。

## 貸し出しと返却

- 貸出中の一覧から、ボタン 1 つで返却します。返却日に今日が入り、資産は「在庫」に戻って「使う人」が空になります（そのあいだに管理者が資産の状態を変えていたら、資産はそのままです）。
- 資産番号か名前で、貸し出せる資産（在庫・使用中）を探して、借りる人・返却予定日（今日から 1 年以内）・備考を入れて貸し出します。貸出のデータができ、資産は「貸出中」・「使う人」は借りる人になります。
- 貸し出し・返却ができるのは、資産と貸出の両方のテーブルにデータを編集する権限がある人だけです。ほかの人には、ボタンが出ません。

## 棚卸し

- 「棚卸し」で、棚卸名と実施日を入れて始めます（資産パックの「棚卸」のデータができ、担当者は自分です）。
- 棚卸しのページで、資産番号を入れるか、QR ラベル・バーコードを読んで「記録する」を押します。結果（あり・見つからない・破損）と見つけた場所も入れられます。同じ資産をもう一度記録すると、その行が変わります（1 回の棚卸しで 1 資産 1 行）。記録は資産パックの「棚卸の明細」（棚卸の子のデータ）です。
- バーコードリーダーは、入力の欄にそのまま読めます。スマホでは「カメラで読む」（BarcodeDetector に対応するブラウザーだけ）か、スマホのカメラで QR ラベルを読んで開いた資産のページから「あり」などを押します（60 日以内の棚卸しが出ます）。
- まだの資産の一覧（廃棄済みを除く）から、ボタン 1 つで「あり」にできます。最後に「残りを『見つからない』にする」で、まだの資産をまとめて記録します。
- 棚卸しができるのは、棚卸と棚卸の明細の両方のテーブルにデータを編集する権限がある人だけです。

## QR ラベル

- 資産ごとに、アプリの資産のページを開く QR と、資産番号・名前のラベルを出します（1 回に 200 件まで、資産番号か名前で絞れます）。「印刷する」でラベルだけを印刷します。
- QR は Exment の QR コード（7.3.0 から）で作ります。

## 保守の期限

- 資産パックには保守の列がありません。管理者がホームの「『次の保守の日』の列を足す」を押すと、資産に日付の列 `maintenance_date`（次の保守の日）を足し、資産のフォームの最後に置きます。同じ名前の列がもうあるときは、その列をそのまま使います（変えません）。
- ホームに、保守の日が過ぎたものと 30 日以内のものの数と一覧が出ます。資産のページにも出ます。

## 資産のページ

- 資産の項目・保守の日・貸出の記録（新しい順）・申請。ここからも貸し出し・返却と、棚卸しの記録ができます。「データの画面で開く」で Exment のふつうの画面に行きます。

<!-- photo: assets-stocktake-ja.png : 棚卸しのページ（進み具合・まだの資産） -->

<!-- photo: assets-labels-ja.png : QR ラベル -->

## できないこと・注意

- 資産パックが無いと使えません。
- 修理中・廃棄済み・貸出中の資産は、貸し出せません。返却予定日は、今日から 1 年以内です。
- 返す日や保守の日が近づいても、メールは送りません。ホームで見るか、Exment の通知の設定を使います。
- 「カメラで読む」は、バーコードを読む機能（BarcodeDetector）のあるブラウザーだけで使えます。無いときは、スマホのカメラで QR ラベルを読んで、資産のページから記録します。
- QR ラベルは 1 回に 200 件まで、1 回の棚卸しで扱うのは 5,000 件までです。まだの資産は、最初の 200 件を表示します。貸し出せる資産を探す画面は 50 件まで表示するので、多いときは絞ってください。
- 減価償却などの会計の計算はしません。

「暗号化して保存」（Exment 7.3.0 以降）の列は、この画面でも伏せ字（****1234）で出ます。資産番号・資産名・棚卸名は、見分けられなくなるので暗号化しないでください。

## プラグインを消したあとに残る物

- 資産・貸出・棚卸などのデータは、資産パックの表の物なので、そのまま残ります。
- 資産に足した「次の保守の日」の列も残ります。いらなければ、管理者が Exment の画面で消してください。列を消すと、中の日付も消えます。
- 左のメニューの「資産のアプリ」は、プラグインを消すと出なくなります。もう一度入れると、同じ場所に出ます。
- 「機能の管理」のオン・オフは、前のまま残ります。
- 入れ直したあとは、アプリを開いて「これらの役割グループに権限を付ける」をもう 1 回押してください。押すまで、管理者でない人はアプリを開けません。

## 言葉

画面の言葉は、日本語・英語・ドイツ語・スペイン語・韓国語・ベトナム語・中国語（簡体）です。

## Unreleased

- はじめての版（ホーム・貸し出しと返却・資産のページ、機能の管理の行、メニュー）。
- 棚卸し（資産番号・バーコード・QR・スマホのカメラで記録、まだの資産、残りを「見つからない」に）、QR ラベルの印刷、保守の期限（列を足すボタン・ホームの数と一覧）。

## 試す

```
php assets/tools/test-lending.php   # 貸し出しと返却の決まり（Exment なし）
php assets/tools/test-stocktake.php # 棚卸しと保守の期限の決まり（Exment なし）
php assets/tools/test-words.php     # 画面の言葉が 7 つの言語にそろっているか
```

---

<a id="english"></a>

## What it is

The asset app on the asset pack of Exment 7.3 (assets, asset requests, stocktakes, lendings). The data stays in ordinary Exment tables, so their columns, views, permissions and API work as usual.

| Folder | Plugin |
|---|---|
| [`ExmentAssets/`](ExmentAssets/) | Exment Plugin Assets — plugin name `ExmentAssets`, URL `/admin/plugins/exment_assets` |

- Needs Exment 7.3.0 or later (PHP 8.2 or later); also in `exment_requires` of config.json.
- In development (not released yet).

<!-- photo: assets-home-en.png : the home (tiles, open lendings, maintenance dates) -->

## Installing (an administrator)

1. Install the template "Asset pack", and put the people who handle assets in its role groups "Asset managers" and "Asset users".
2. Download `ExmentAssets-<version>.zip` from the [releases on GitHub](https://github.com/exceedone/exment-plugins/releases?q=ExmentAssets&expanded=true) and upload it in **Admin setting → Plugins**. Upload the zip; do not copy the files.
3. Turn on "Asset app (asset management)" in Feature management (off at first). "Asset app" appears first in the group "Assets" of the left menu.
4. Open "Asset app". When the box "Permission to use this app" is shown, press "Give these role groups the permission". Until then, only administrators can open the app. The permission can be changed later on the page of the role group.
5. To use maintenance dates, press "Add the column 'Next maintenance'" on the home.

## How to use it

1. **Lend**: on "Lend and return", find the asset by its number or name, enter the borrower and the due date, and press "Lend".
2. **Return**: press "Return" in the list "Lent now".
3. **Take stock**: start one on "Stocktakes" with a name and a date, then type an asset number or read a QR label and press "Record". At the end, record the rest as missing.
4. **Label**: narrow the assets on "QR labels" and press "Print".
5. **Edit and export**: add and edit assets, and export them as CSV or Excel, on Exment's ordinary pages.


Who may use it and what they may do is decided by the permissions of the tables of the asset pack (the role groups "Asset managers" and "Asset users").

## Home

- Tiles: the assets (not disposed), by status (in use, in stock, lent, in repair), late lendings, lendings due within 7 days.
- The open lendings (the late ones first) and what you borrow.
- Only the rows the person may see are counted (Exment's permissions).

## Lending and returning

- Return a lending with one button: today is written as the return date, the asset goes back to "in stock" with no user (if an administrator changed its status meanwhile, the asset is left as it is).
- Find an asset that can be lent (in stock or in use) by its number or name, and lend it with the borrower, the due date (within a year) and a note: a lending is written, the asset becomes "lent" and its user the borrower.
- Only those who may edit the data of both the assets and the lendings can lend and return; the others do not see the buttons.

## Stocktakes

- "Stocktakes": start one with a name and a date (a row of the pack's stocktakes, with you as its person).
- On its page, type an asset number or read a QR label or a barcode, and press "Record", with the result (found, missing, damaged) and where it was found. Recording an asset again changes its line (one line an asset a stocktake). The lines are the pack's stocktake lines (children of the stocktake).
- A barcode reader types into the box. On a phone, use "Read with the camera" (browsers with BarcodeDetector), or read the QR label with the phone's camera and press "Found" on the asset's page that opens (stocktakes of the last 60 days are offered).
- The assets not counted yet (not disposed) are listed with a "Found" button; "Record the rest as missing" records the others at the end.
- Only those who may edit the data of both the stocktakes and their lines can record.

## QR labels

- A label an asset: a QR code that opens the asset's page in the app, its number and name (up to 200 at a time, searched by number or name). "Print" prints the labels only.
- The QR codes are made by Exment's QR code (7.3.0 and later).

## Maintenance dates

- The asset pack has no maintenance column. An administrator presses "Add the column 'Next maintenance'" on the home: a date column `maintenance_date` is added to the assets, at the end of their form. A column of that name that is there already is used as it is (never changed).
- The home shows the number and the list of the assets whose date is past or within 30 days; the asset's page shows it too.

Encrypted columns (Exment 7.3.0 or later) are shown masked (****1234) on these screens too. Do not encrypt the numbers and names of assets and the names of stocktakes: nobody could tell them apart.

## The page of an asset

- Its values, its maintenance date, its lendings (newest first) and its requests; lend, return or record it in a stocktake from there too. "Open in the data page" goes to Exment's ordinary page.

<!-- photo: assets-stocktake-en.png : the page of a stocktake (progress, the assets left) -->

<!-- photo: assets-labels-en.png : QR labels -->

## Limits and notes

- It needs the asset pack.
- An asset in repair, disposed or already lent cannot be lent. The due date is within a year from today.
- No mail is sent when a due date or a maintenance date is near. Look at the home, or set up a notification in Exment.
- "Read with the camera" works only in browsers that can read barcodes (BarcodeDetector). In others, read the QR label with the phone's camera and record it on the page of the asset.
- Up to 200 QR labels at a time, and up to 5,000 assets in a stocktake; the first 200 of the assets left are listed. The search for assets to lend lists up to 50, so narrow it when there are more.
- It makes no accounting calculations such as depreciation.

## What stays when the plugin is deleted

- The assets, the lendings and the stocktakes are data of the asset pack, and stay.
- So does the column "Next maintenance" added to the assets. If you do not need it, an administrator can delete it in Exment. A column takes its dates with it.
- "Asset app" in the left menu is not shown while the plugin is deleted. Installed again, it is back in its place.
- On or off in Feature management stays as it was.
- After installing it again, open the app and press "Give these role groups the permission" once more. Until then, only administrators can open the app.

## Languages

Japanese, English, German, Spanish, Korean, Vietnamese and Chinese (Simplified).

## Unreleased

- The first version (home, lending and returning, the page of an asset, the row in Feature management, the menu).
- Stocktakes (recorded by number, barcode, QR or a phone's camera; the assets left; the rest as missing), printing QR labels, maintenance dates (the button that adds the column; the number and list on the home).

## Tests

```
php assets/tools/test-lending.php   # the rules of lending and returning (no Exment)
php assets/tools/test-stocktake.php # the rules of stocktakes and maintenance dates (no Exment)
php assets/tools/test-words.php     # the words of the screens in the 7 languages
```
