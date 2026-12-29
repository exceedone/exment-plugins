# Exment Plugin Requests（申請・承認）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

Exment 7.3 の申請パック（稟議・経費精算と経費明細・出張申請・支払い申請・休暇申請）の上で動く、申請と承認のアプリです。データは Exment のふつうのテーブルのまま、承認は申請パックの Exment のワークフロー（申請中 → 承認済み／差し戻し）のままです。このアプリが独自の承認の流れを持つことはありません。

| フォルダ | プラグイン |
|---|---|
| [`ExmentRequests/`](ExmentRequests/) | Exment Plugin Requests（申請・承認） — 内部名 `ExmentRequests`・URL `/admin/plugins/exment_requests` |

- 動く Exment: 7.3.0 以上（PHP 8.2 以上）。config.json の `exment_requires` にも書いてあります。
- 開発中です（まだ公開していません）。

<!-- photo: requests-home-ja.png : ホーム（数字のタイル・承認の受け箱・自分の申請） -->

## 入れ方（管理者）

1. テンプレートの「申請パック」を入れます。申請者・承認者を、申請パックの役割グループ「申請者」「承認者」に入れます。
2. [GitHub の Releases](https://github.com/exceedone/exment-plugins/releases?q=ExmentRequests&expanded=true) から `ExmentRequests-<版>.zip` をダウンロードして、**管理者設定 → プラグイン** でアップロードします。ファイルを直接コピーするのではなく、zip をアップロードしてください。
3. 「機能の管理」で「申請と承認のアプリ」をオンにします（はじめはオフ）。左のメニューの「申請・承認」のグループの先頭に「申請のアプリ」が出ます。
4. 「申請のアプリ」を開きます。「このアプリを使う権限」の欄が出たら、「これらの役割グループに権限を付ける」を押します。押すまで、管理者でない人はアプリを開けません。付けた権限は、あとで役割グループの画面で変えられます。

## 使い方

1. **申請する**：ホームの「新しい申請」から種類を選びます。Exment の作る画面が開くので、入力して保存し、その画面のワークフローのボタンで申請します。
2. **たしかめる**：ホームの「自分の申請（新しい順）」に出ます。差し戻された数や、今月の経費精算の合計も、ホームで見られます。
3. **承認する**：承認者は「承認の受け箱」で「開く」を押し、開いた画面のワークフローのボタンで承認するか、差し戻します。
4. **書き出す**：申請の種類ごとの Exment の一覧の画面から、いつものように CSV や Excel に書き出せます。


## ホーム

- 新しい申請のボタン（申請できる種類だけ。Exment の作る画面が開きます）。
- 数字のタイル: 承認を待っているもの（自分が対応）、自分の申請の申請中・差し戻し・承認済み、自分の経費精算の今月・先月の合計（件数・承認済みの額）。
- 承認の受け箱（最初の 10 件）、自分の申請（新しい順）、自分の申請の種類ごと・状態ごとの数。
- 経費精算を自分のぶんより多く見られる人（承認者など）には、見られるすべての経費精算の今月・先月の合計も出します。どの数字も、その人が見る権限のある行だけで数えます。

## 承認の受け箱

- いま自分が承認・差し戻しをできる申請です。Exment のヘッダーのワークフローのアイコンと同じ一覧（Exment のワークフローのタスク）を、申請パックの表に絞って出します。見る権限のない申請は出ません。
- 「開く」で Exment のデータの画面が開きます。承認・差し戻しは、その画面のワークフローのボタンでします。

<!-- photo: requests-inbox-ja.png : 承認の受け箱 -->

## できないこと・注意

- 申請パックが無いと使えません。対象は、申請パックの 5 種類（稟議・経費精算・出張申請・支払い申請・休暇申請）です。自分で作った申請のテーブルは出ません。
- 受け箱の一覧の上では、承認・差し戻しはできません。まとめて承認する機能もありません。
- 承認の順番や担当者は、このアプリでは変えられません。Exment のワークフローの設定で変えます。
- このアプリは、お知らせのメールを送りません。知らせは、Exment のワークフローの通知を使います。
- 受け箱は 200 件まで、自分の申請は種類ごとに新しい 1,000 件までで表示し、数えます。経費精算の合計は、先月のはじめから先の申請日の 5,000 件までで計算します。

## プラグインを消したあとに残る物

- 申請のデータと、承認の流れ（Exment のワークフロー）は、申請パックの物なので、そのまま残って動きます。
- 左のメニューの「申請のアプリ」は、プラグインを消すと出なくなります。もう一度入れると、同じ場所に出ます。
- 「機能の管理」のオン・オフは、前のまま残ります。
- 入れ直したあとは、アプリを開いて「これらの役割グループに権限を付ける」をもう 1 回押してください。押すまで、管理者でない人はアプリを開けません。

## 言葉

画面の言葉は、日本語・英語・ドイツ語・スペイン語・韓国語・ベトナム語・中国語（簡体）です。状態の名前（申請中など）は、Exment のワークフローの名前をそのまま出します。

## Unreleased

- はじめての版（ホーム・承認の受け箱、機能の管理の行、メニュー、申請パックの役割グループへのプラグインの権限）。

## 試す

```
php requests/tools/test-summary.php   # 数え方と月の合計（Exment なし）
php requests/tools/test-words.php     # 画面の言葉が 7 つの言語にそろっているか
```

---

<a id="english"></a>

## What it is

The request app on the request pack of Exment 7.3 (approvals 稟議, expense claims and their lines, business trips, payments, leave). The data stays in ordinary Exment tables, and approvals stay Exment's workflow of the pack (submitted → approved / sent back). The app has no approval flow of its own.

| Folder | Plugin |
|---|---|
| [`ExmentRequests/`](ExmentRequests/) | Exment Plugin Requests — plugin name `ExmentRequests`, URL `/admin/plugins/exment_requests` |

- Needs Exment 7.3.0 or later (PHP 8.2 or later); also in `exment_requires` of config.json.
- In development (not released yet).

<!-- photo: requests-home-en.png : the home (tiles, approval inbox, your requests) -->

## Installing (an administrator)

1. Install the template "Request pack", and put the applicants and approvers in its role groups "Applicants" and "Approvers".
2. Download `ExmentRequests-<version>.zip` from the [releases on GitHub](https://github.com/exceedone/exment-plugins/releases?q=ExmentRequests&expanded=true) and upload it in **Admin setting → Plugins**. Upload the zip; do not copy the files.
3. Turn on "Request app" in Feature management (off at first). "Requests app" appears first in the group "Requests & approvals" of the left menu.
4. Open "Requests app". When the box "Permission to use this app" is shown, press "Give these role groups the permission". Until then, only administrators can open the app. The permission can be changed later on the page of the role group.

## How to use it

1. **Make a request**: choose the kind under "New requests" on the home. Exment's page to add one opens; fill it in, save it, and submit it with the workflow button of that page.
2. **Follow it**: it is in "My requests" on the home, which also shows how many were sent back and the total of your expense claims this month.
3. **Approve**: an approver presses "Open" in the approval inbox, and approves or sends back with the workflow buttons of the page that opens.
4. **Export**: export each kind of request as CSV or Excel from its list in Exment, as usual.


## Home

- Buttons for new requests (the kinds you may add; Exment's page to add one opens).
- Tiles: waiting for your approval, your requests submitted / sent back / approved, your expense claims this month and last month (count, approved amount).
- The approval inbox (first 10), your requests (newest first), your requests by kind and status.
- Those who may see more expense claims than their own (approvers, for example) also see the totals of all the claims they may see. Every number counts only the rows the person may see.

## Approval inbox

- The requests you can approve or send back now: Exment's own list of workflow tasks (the workflow icon of the header), kept to the tables of the request pack. A request you may not see is not listed.
- "Open" goes to Exment's page of the record; approve or send back with its workflow buttons.

<!-- photo: requests-inbox-en.png : the approval inbox -->

## Limits and notes

- It needs the request pack, and covers its five kinds (approvals, expense claims, business trips, payments, leave). Request tables you made yourself are not shown.
- You cannot approve or send back on the list of the inbox itself, nor several requests at once.
- The steps and the approvers are not changed in this app but in the settings of Exment's workflow.
- The app sends no mail of its own. For notices, use the notifications of Exment's workflow.
- The inbox shows up to 200 requests; your own requests are shown and counted up to the newest 1,000 of each kind. The totals of expense claims are made from up to 5,000 claims dated since the first day of last month.

## What stays when the plugin is deleted

- The requests and their approval (Exment's workflow) are of the request pack: they stay, and go on working.
- "Requests app" in the left menu is not shown while the plugin is deleted. Installed again, it is back in its place.
- On or off in Feature management stays as it was.
- After installing it again, open the app and press "Give these role groups the permission" once more. Until then, only administrators can open the app.

## Languages

Japanese, English, German, Spanish, Korean, Vietnamese and Chinese (Simplified). The names of the statuses are those of Exment's workflow.

## Unreleased

- The first version (home, approval inbox, the row in Feature management, the menu, the plugin permission of the pack's role groups).

## Tests

```
php requests/tools/test-summary.php   # counting and the monthly totals (no Exment)
php requests/tools/test-words.php     # the words of the screens in the 7 languages
```
