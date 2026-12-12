# Exment Plugin Requests（申請・承認）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

Exment 7.3 の申請パック（稟議・経費精算と経費明細・出張申請・支払い申請・休暇申請）の上で動く、申請と承認のアプリです。データは Exment のふつうのテーブルのまま、承認は申請パックの Exment のワークフロー（申請中 → 承認済み／差し戻し）のままです。このアプリが独自の承認の流れを持つことはありません。

| フォルダ | プラグイン |
|---|---|
| [`ExmentRequests/`](ExmentRequests/) | Exment Plugin Requests（申請・承認） — 内部名 `ExmentRequests`・URL `/admin/plugins/exment_requests` |

- 動く Exment: 7.3.0 以上（PHP 8.2）。config.json の `exment_requires` にも書いてあります。
- 開発中です。いまあるのは、ホームと承認の受け箱です。

## 使いはじめる

1. テンプレートの「申請パック」を入れます（管理者）。申請者・承認者を、申請パックの役割グループ「申請者」「承認者」に入れます。
2. このプラグインを入れて、管理者設定の「機能の管理」で「申請と承認のアプリ」をオンにします（はじめはオフ）。
3. 管理者が一度アプリを開くと、役割グループ「申請者」「承認者」にこのプラグインを使う権限が付きます（1 回だけ。あとで管理者が変えた権限はそのままです）。左のメニューの「申請・承認」のグループの先頭に「申請・承認」が出ます。

## ホーム

- 新しい申請のボタン（申請できる種類だけ。Exment の作る画面が開きます）。
- 数字のタイル: 承認を待っているもの（自分が対応）、自分の申請の申請中・差し戻し・承認済み、自分の経費精算の今月・先月の合計（件数・承認済みの額）。
- 承認の受け箱（最初の 10 件）、自分の申請（新しい順）、自分の申請の種類ごと・状態ごとの数。
- 経費精算を自分のぶんより多く見られる人（承認者など）には、見られるすべての経費精算の今月・先月の合計も出します。どの数字も、その人が見る権限のある行だけで数えます。

## 承認の受け箱

- いま自分が承認・差し戻しをできる申請です。Exment のヘッダーのワークフローのアイコンと同じ一覧（Exment のワークフローのタスク）を、申請パックの表に絞って出します。見る権限のない申請は出ません。
- 「開く」で Exment のデータの画面が開きます。承認・差し戻しは、その画面のワークフローのボタンでします。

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

- Needs Exment 7.3.0 or later (PHP 8.2); also in `exment_requires` of config.json.
- In development: the home and the approval inbox.

## Getting started

1. Install the template "Request pack" (an administrator), and put the applicants and approvers in its role groups "Applicants" and "Approvers".
2. Install this plugin and turn on "Request app" in Admin setting → Feature management (off at first).
3. The first time an administrator opens the app, the role groups "Applicants" and "Approvers" are given the permission to use the plugin (once; a change an administrator makes later stays). "Requests & approvals" appears first in the group "Requests & approvals" of the left menu.

## Home

- Buttons for new requests (the kinds you may add; Exment's page to add one opens).
- Tiles: waiting for your approval, your requests submitted / sent back / approved, your expense claims this month and last month (count, approved amount).
- The approval inbox (first 10), your requests (newest first), your requests by kind and status.
- Those who may see more expense claims than their own (approvers, for example) also see the totals of all the claims they may see. Every number counts only the rows the person may see.

## Approval inbox

- The requests you can approve or send back now: Exment's own list of workflow tasks (the workflow icon of the header), kept to the tables of the request pack. A request you may not see is not listed.
- "Open" goes to Exment's page of the record; approve or send back with its workflow buttons.

## Languages

Japanese, English, German, Spanish, Korean, Vietnamese and Chinese (Simplified). The names of the statuses are those of Exment's workflow.

## Unreleased

- The first version (home, approval inbox, the row in Feature management, the menu, the plugin permission of the pack's role groups).

## Tests

```
php requests/tools/test-summary.php   # counting and the monthly totals (no Exment)
php requests/tools/test-words.php     # the words of the screens in the 7 languages
```
