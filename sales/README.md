# Exment Plugin Sales（販売管理）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

見積・注文請書・納品書・請求書・領収書を作る画面です。左に入力して、右にその場の A4 を見ながら作ります。データは、Exment の営業パックの表に保存されます。ふつうの一覧・API・検索・権限・ワークフローは、そのまま使えます。

| フォルダ | プラグイン |
|---|---|
| [`ExmentSales/`](ExmentSales/) | Exment Plugin Sales（販売管理） — 内部名 `ExmentSales`・URL `/admin/plugins/exment_sales` |

- 動く Exment：7.3.1 以上（PHP 8.2 以上。営業パックの帳票の表と、帳票のレイアウトを使います）
- 開発中です。いまあるのは、作る・直す画面と、最近のものの一覧です。

## 作る画面

- **左に入力、右に A4**：入力するたびに、Exment の帳票のレイアウトで描いた A4 が右に出ます（保存はしません）。スマホでは「入力」「プレビュー」のタブで切りかえます。
- **明細**：品名・数量・単位・単価・税率を入れると、金額（数量 × 単価、1 円未満は切り捨て）をその場で出します。「品目から」を選ぶと、品番・品名・単位・単価・税率が入ります（あとから直せます）。
- **小計・消費税・合計**：税率ごとに 1 回だけ端数を切り捨てて、その場で出します。Exment が保存のときに書く数字と同じなので、保存の前と後で数字は変わりません。請求書の「税の計算」が税込なら、税込で計算します。
- **かんたん／くわしく**：初めは「かんたん」です。「くわしく」にすると、品目・品番・行の種類・明細の備考・案件・状態などが出ます。どちらにしたかは、そのブラウザーに覚えておきます。
- **番号とお支払期限**：番号は、保存のときに Exment が決めます（INV-202612-0001 など）。請求書のお支払期限は、空のまま保存すると、顧客の締め日とお支払いのきまり（なければ翌月末）から入ります。画面には「この顧客のきまりでは 2027-01-31 です」と出ます。
- **自社の情報が足りないとき**：帳票の種類に要る自社の情報（請求書なら登録番号と振込先など）がないと、▲ を出します。管理者には、発行元の設定へのリンクも出ます。
- **保存して請求書も作る**：見積・注文請書・納品書の画面から、同じ顧客・件名・備考・明細の請求書を作って、その画面を開きます。
- **PDF**：保存したあとは、上の「PDF」でその帳票の PDF を開けます。発行して添付に残すのは、データの画面の「帳票」のボタンからです。

## 権限

- Exment の権限のままです。帳票を作れるのは、その表に作る権限のある人です。直せるのは、そのデータを直せる人です。
- 選べる顧客と品目は、その人が見られるものだけです。
- プレビューは、Exment の保存前のプレビュー（`data/{表}/document_preview/{レイアウト}`）を使います。返ってきた HTML は、どの値もエスケープされています。それを、スクリプトの動かない枠（`sandbox`）に出します。

## 使いはじめ

1. Exment を 7.3.1 以上にします。
2. **管理者設定 → 機能の管理** で、「営業（CRM/SFA）」と「帳票のレイアウト」を「使う」にします。
3. **帳票のレイアウト** の画面で「営業のパックの帳票を作る」を押し、中身を確かめてから「有効にする」を押します（プレビューに要ります）。
4. **発行元の設定** で、会社の名前・住所・登録番号・振込先・印影を入れます。
5. このプラグインを入れて、**機能の管理** で「販売管理」を「使う」にします（はじめはオフで、オフの間は画面もメニューも出ません）。左のメニューに「販売管理」が出ます。URL は `/admin/plugins/exment_sales` です。

- 前からこのプラグインを使っているサイトは、更新のあとも「使う」のままです。
- 左のメニューの入口は、1 回だけ作ります。メニューの管理で消すと、もう出ません。もう一度出すときは、メニューの管理で足します。

「暗号化して保存」（Exment 7.3.0 以降）の列は、この画面でも伏せ字（****1234）で出ます。顧客名・品名・件名・帳票の番号は、見分けられなくなるので暗号化しないでください。

## プラグインを消したあとに残る物

- 見積・請求書などの帳票、顧客、品目、発行元の設定、帳票のレイアウトは、Exment の物なので、そのまま残ります。
- 毎月の自動作成の予約も残り、**そのあとも Exment が請求書を作ります**。止めるときは、予約のデータの画面で止めてください。
- 左のメニューの「販売管理」は、プラグインを消すと出なくなります。もう一度入れると、同じ場所に出ます。
- 「機能の管理」のオン・オフは、前のまま残ります。
- 役割グループに付けた、このプラグインを使う権限は、入れ直したあとにもう一度付けてください。

## 言葉

画面の言葉は、日本語・英語・ドイツ語・スペイン語・韓国語・ベトナム語・中国語（簡体）です。

## テスト

```
php sales/tools/test-calc.php     # 金額・税率ごとの消費税・お支払期限（Exment と同じ数字）
php sales/tools/test-editor.php   # 帳票の種類と、フォームから来た値の整え方
php sales/tools/test-feature.php  # 機能の管理の行（更新したサイトはオンのまま、新しく入れたらオフ）
```

---

<a id="english"></a>

## What this is

A screen to write quotes, order confirmations, delivery notes, invoices and receipts. You write on the left while the A4 page is drawn on the right. The data is kept in the tables of Exment's sales pack, so the usual lists, API, search, permissions and workflows work as they are.

| Folder | Plugin |
|---|---|
| [`ExmentSales/`](ExmentSales/) | Exment Plugin Sales (Sales management) — internal name `ExmentSales`, URL `/admin/plugins/exment_sales` |

- Exment 7.3.1 or later, PHP 8.2 or later (the tables of the documents of the sales pack, and the document layouts)
- Off at first: turn on "Sales management" in **Feature management**. While it is off there is no page and no menu; then "Sales management" is in the left menu.
- A site that already uses the plugin keeps it on after the update.
- The entry in the left menu is made once. Deleted in the menu settings, it does not come back; add it there to have it again.
- In development: the screen to write and change a document, and a list of the recent ones.

## The screen

- **Input on the left, A4 on the right.** As you type, the A4 page drawn with Exment's document layout shows on the right; nothing is saved. On a phone, the tabs "Input" and "Preview" switch between them.
- **Lines.** Each line's amount is quantity × unit price, rounded toward zero. "From the items" fills the code, name, unit, price and rate, which you can still change.
- **Subtotal, tax and total**, with the tax rounded once per rate. These are the same numbers Exment writes when the document is saved, so they do not change on save. An invoice with tax-included prices is computed with the tax included.
- **Simple / More.** "More" shows the item, item code, line type, line note, deal, status and so on. The browser remembers the choice.
- **Number and due date.** Exment gives the number when the document is saved. An invoice saved without a due date gets one from its customer's closing day and payment terms (else the end of the next month); the screen shows the date that will be used.
- **What your company lacks.** A ▲ shows when the issuer lacks something this kind of document needs. Administrators also get a link to the issuer settings.
- **Save and make the invoice.** From a quote, an order confirmation or a delivery note, this makes an invoice with the same customer, subject, note and lines, and opens it.
- **PDF.** Once saved, "PDF" opens the PDF. Issuing it and keeping it as an attachment is done from the Documents button of the data page.

Encrypted columns (Exment 7.3.0 or later) are shown masked (****1234) on these screens too. Do not encrypt the names of customers and items, the subjects and the numbers of the documents: nobody could tell them apart.

## What stays when the plugin is deleted

- The documents, the customers, the items, the issuer settings and the document layouts are Exment's, and stay.
- So do the monthly schedules: **Exment goes on making their invoices.** To stop one, turn it off on its data page.
- "Sales management" in the left menu is not shown while the plugin is deleted. Installed again, it is back in its place.
- On or off in Feature management stays as it was.
- Give the role groups the permission to use this plugin again after installing it again.

## Languages

Japanese, English, German, Spanish, Korean, Vietnamese and Chinese (Simplified).

## Tests

```
php sales/tools/test-calc.php
php sales/tools/test-editor.php
php sales/tools/test-feature.php
```
