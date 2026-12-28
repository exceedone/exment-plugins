# Exment Plugin CRM（営業）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

Exment 7.3 の営業パック（顧客・担当者・案件・見積・契約・活動）の上で動く、営業のアプリです。データは Exment のふつうのテーブルのままなので、項目・ビュー・権限・API はそのまま使えます。

| フォルダ | プラグイン |
|---|---|
| [`ExmentCRM/`](ExmentCRM/) | Exment Plugin CRM（営業） — 内部名 `ExmentCRM`・URL `/admin/plugins/exment_crm` |

- 動く Exment: 7.3.0 以上（PHP 8.2）
- 画面の言葉は、日本語・英語・ドイツ語・スペイン語・韓国語・ベトナム語・中国語（簡体）です。
- 開発中です。いまあるのは、骨組み（機能の管理の行・メニュー・セットアップ・目標の表・営業パックの列）と、ホーム・パイプライン・案件のページです。今日の訪問とフォロー・予実は、次の版から入ります。

## ホーム

- 数字のタイル: 受注・見込み（確度をかけた額も）・予実・進行中の案件・今日の活動・期限をすぎたフォロー・14 日以内に有効期限の見積・60 日以内に終わる契約。
- 「自分／チーム／全体」と「今月／今四半期／今年」を切りかえます。チームは、自分と同じ組織の人です。
- 月ごとの受注と見込みのグラフ（5 か月前から 3 か月先まで）と、「今日やること」（今日のまだの活動・期限をすぎたフォロー）を出します。
- 数字は、その人が見られる行だけで数えます（Exment の権限のまま）。
- 「自分」「チーム」の見積と契約は、つながった案件の担当者（案件が無ければ顧客の担当者）で数えます。どちらにもつながっていない見積と契約は「全体」だけで数えます。
- **受注（実績）** は、段階が「受注」で、**受注日がその期間に入る** 案件の金額の合計です。受注日の無い案件は数えません。**見込み** は、まだ終わっていない案件のうち、受注予定日がその期間に入るものです。確度の重みは A 80%・B 50%・C 20% です。
- 目標は、二重に数えないようにします。自分は自分の目標です。チームは組織の目標で、無ければメンバーの目標の合計です。全体は会社の目標（担当者も組織も無いもの）で、無ければ組織の目標の合計、それも無ければ担当者の目標の合計です。
- Exment のダッシュボードにも、ダッシュボードの「プラグイン」の箱として置けます（自分の今月の数字）。

## パイプライン

- 段階（問い合わせ・提案・見積・受注・失注）ごとの列に、案件のカードを並べます。列ごとに件数と金額の合計を出します。
- カードには、案件名・顧客・金額・確度・受注予定日（受注は受注日）・次のアクション日（すぎたら赤）・担当者が出ます。
- まだ終わっていない案件は、全部出します。受注と失注の列は、えらんだ期間のものだけです（受注は受注日、失注は最後に変えた日）。
- 「自分／チーム／全体」・期間・確度で絞れます。
- カードを別の列へドラッグすると、段階が変わります。カードの「段階を変える」からも変えられます（スマホ・キーボード）。
  - 受注にするときは、受注日（初めは今日）と金額を確かめる小さい窓が出ます。
  - 失注にするときは、失注の理由をえらぶ窓が出ます。
- 変えられるのは、Exment でその案件を変える権限がある人だけです。ワークフローが止めている案件は動かせません。
- どの画面で保存しても（Exment の画面・インポート・API も）、次のことをします（event のプラグイン）。
  - 段階が変わったら、案件に「段階: 提案 → 受注」のコメントを残します。
  - 受注日の無いまま受注になったら、受注日に今日を入れます。
- 段階の変更のコメントは、初めは知らせを出しません。知らせがほしいときは、管理者が案件の表に知らせ（コメントのとき）を足せます。

## 案件のページ

- パイプラインとホームから、案件をクリックすると開きます。
- 上に案件の要点を出します（段階・金額・確度・受注予定日か受注日・次のアクション日・顧客・担当者）。そこから段階も変えられます（パイプラインと同じ窓）。
- **タイムライン**: 活動・コメント・段階の変更（event のプラグインが残したコメント）・見積・契約を、新しい順に 1 本にならべます。
- **活動を足す**: 種類・日時・状態・件名・メモを入れます。状態をえらばないと、日時が先なら「予定」、すぎていれば「済み」になります。顧客と担当者（自分）は自動で入ります。
- 右に、その案件の見積（有効期限・合計）と契約（期間・自動更新・金額）の一覧を出します。「見積を作る」「契約を作る」は、案件・顧客・件名（契約は金額も）が入った Exment の作る画面を開きます。保存するまで何もできません。
  - これは Exment 7.3 のコピーの設定（作る画面でのコピー）を使います。セットアップが「案件 → 見積」「案件 → 契約」の 2 つを 1 回だけ作ります。案件の画面と、見積・契約の作る画面にも、そのボタンが出ます。管理者は、ほかのコピーの設定と同じように、変えたり消したりできます（消すと、何も入っていない作る画面が開きます）。
- 出すのは、その人が見られる行だけです。活動を足せるのは、活動の表に書く権限がある人だけです。

## 使いはじめ

1. **管理者設定 → 機能の管理** で「営業（CRM/SFA）」を「使う」にします（営業パックの表ができます）。
2. 同じ画面で「営業のアプリ」を「使う」にします（初めは使わない設定です）。
3. 左のメニューの **営業・顧客 → 営業のアプリ** を開き、システムの管理者が **セットアップ** を押します。

使える人は、営業の表の権限（役割グループ「営業」）で決まります。

## セットアップがすること

- 表「営業の目標」（`crm_target`：月・担当者・組織・目標の金額）を作ります。
- 営業パックの表に、次の列が **無いときだけ** 足します（Exment 7.3.1 の営業パックと同じ名前・同じ型）。同じ名前の列があるときは、その列を変えません。何回押しても同じです。

| 表 | 列 | 型 |
|---|---|---|
| sales_deal 案件 | `won_date` 受注日・`next_action_date` 次のアクション日 | 日付 |
| sales_deal 案件 | `lost_reason` 失注の理由・`source` 流入元 | 選択肢 |
| sales_customer 顧客 | `source` 流入元 | 選択肢 |
| sales_activity 活動 | `status` 状態（予定／済み）・`contact` 相手の担当者 | 選択肢・テーブルの選択 |
| sales_quote_detail 見積明細 | `tax_rate` 税率（10／8／0） | 選択肢 |

- 列と選択肢の名前は、Exment の営業パックと同じ 7 か国語の字です。サイトの既定の言語の名前を使い（その言語が無いときは英語）、ほかの言語の名前も入れます。
- 足した列は、その表のフォームの最後に入ります（見積明細は、見積のフォームの明細の欄）。
- 役割グループ「営業」に、このアプリと目標の表（見るだけ）を使える権限を付けます。

「暗号化して保存」（Exment 7.3.0 以降）の列は、この画面でも伏せ字（****1234）で出ます。顧客名・案件名・活動の件名は、見分けられなくなるので暗号化しないでください。

## テスト

```
php crm/tools/test-plugin-name.php
php crm/tools/test-schema.php
php crm/tools/test-metrics.php
php crm/tools/test-pipeline.php
php crm/tools/test-deal.php
php crm/tools/test-copies.php
```

---

<a id="english"></a>

## What this is

The sales app on the sales pack of Exment 7.3 (customers, contacts, deals, quotes, contracts, activities). The data stays in ordinary Exment tables, so their columns, views, permissions and API work as usual.

| Folder | Plugin |
|---|---|
| [`ExmentCRM/`](ExmentCRM/) | Exment Plugin CRM（営業） — internal name `ExmentCRM`, address `/admin/plugins/exment_crm` |

- Exment 7.3.0 or later (PHP 8.2)
- In development. There are the frame (the row of Feature management, the menu, the setup, the table of targets, the columns of the sales pack), the home, the pipeline and the page of a deal. Today's visits and follow-ups, and plan and results come in the next versions.

## Home

- Tiles: won, forecast (and weighted by probability), against target, open deals, activities today, follow-ups past their date, quotes ending within 14 days, contracts ending within 60 days.
- Switch between mine, team and all, and this month, this quarter and this year. The team is the people of your organizations.
- A chart of won and forecast by month (5 months back to 3 ahead) and "to do today" (activities not done yet, follow-ups past their date).
- The numbers count only the rows the person may see (Exment's permissions).
- For mine and team, quotes and contracts count for the owner of their deal (without a deal, the owner of their customer). Those linked to neither count in "all" only.
- **Won** is the sum of the amounts of the deals in the stage "won" whose **won date is in the period**. A deal without a won date is not counted. **Forecast** is the open deals whose expected close date is in the period, weighted A 80%, B 50%, C 20%.
- A target is not counted twice: mine is the person's; team is the organization's (else the sum of the members'); all is the company's (no owner, no organization), else the organizations', else the people's.
- The tiles can also go on an Exment dashboard as a box of the type "plugin" (my numbers of this month).

## Pipeline

- The deals as cards in a column for each stage (lead, proposal, quote, won, lost), with the count and the total amount of each column.
- A card shows the deal, the customer, the amount, the probability, the expected close date (won: the won date), the next action date (red when past) and the owner.
- Every open deal is shown. The won and lost columns show only the period you choose (won by won date, lost by the day it was last changed).
- Filter by mine, team or all, by the period, and by probability.
- Drag a card to another column to change the stage. "Move to" on the card does the same without a mouse.
  - Won asks for the won date (today at first) and the amount.
  - Lost asks for the lost reason.
- Only a person who may edit the deal in Exment can move it. A deal a workflow locks cannot be moved.
- Whatever screen saves a deal (Exment's screen, the import and the API too), the event plugin:
  - leaves a comment on the deal when its stage changes ("Stage: Proposal → Won")
  - sets the won date to today when a deal becomes won without one
- The comment of a change of stage sends no notice at first. An administrator who wants one can add a notify (on comment) to the deals table.

## The page of a deal

- It opens when you click a deal on the pipeline or the home.
- At the top: the stage, the amount, the probability, the expected close date (won: the won date), the next action date, the customer and the owner. The stage can be changed there too (the same dialogs as the pipeline).
- **Timeline**: the activities, the comments, the changes of stage (the comments the event plugin wrote), the quotes and the contracts in one list, newest first.
- **Add an activity**: type, date and time, status, subject and note. Without a status, a moment to come is planned and a past one is done. The customer and the owner (you) are filled in.
- On the right: the quotes (valid until, total) and the contracts (term, auto renewal, amount) of the deal. "New quote" and "New contract" open Exment's form to make one with the deal, the customer and the title (a contract: the amount too) in it. Nothing is saved until you save.
  - This uses Exment 7.3's copy settings (the copy on the new-record form). The setup makes two, deal → quote and deal → contract, once. Their buttons also show on Exment's deal screen and on the new-record forms of quotes and contracts. An administrator can change or remove them like any copy setting (removed: the empty form opens).
- Only the rows the person may see are shown. Only a person who may write activities can add one.

## Getting started

1. In **Admin settings → Feature management**, turn on "Sales (CRM / SFA)" (it makes the tables of the sales pack).
2. On the same page, turn on "Sales app" (off at first).
3. Open **Sales & customers → Sales app** in the left menu; a system administrator presses **Set up**.

Who may use it is decided by the permissions of the sales tables (the role group "Sales").

## What the setup does

- It makes the table "Sales targets" (`crm_target`: month, owner, organization, target amount).
- It adds the columns in the table above to the tables of the sales pack **only when a table has no column of that name** (the same names and types as the sales pack of Exment 7.3.1). A column of the same name is not changed. Running it again changes nothing.
- The screens are in Japanese, English, German, Spanish, Korean, Vietnamese and Simplified Chinese.
- The names of the columns and their choices are those of Exment's sales pack in its 7 languages: the default language of the site (en when the pack does not have it), with the names in the other languages.
- The added columns go at the end of the form of their table (the quote lines: the lines block of the quote form).
- The role group "Sales" may use the app and read the targets.

Encrypted columns (Exment 7.3.0 or later) are shown masked (****1234) on these screens too. Do not encrypt the names of customers and deals and the subjects of activities: nobody could tell them apart.

## Tests

```
php crm/tools/test-plugin-name.php
php crm/tools/test-schema.php
php crm/tools/test-metrics.php
php crm/tools/test-pipeline.php
php crm/tools/test-deal.php
php crm/tools/test-copies.php
```
