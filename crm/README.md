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
- 開発中です（まだ公開していません）。

<!-- photo: crm-home-ja.png : ホーム（数字のタイル・グラフ・今日やること） -->

## 入れ方（管理者）

1. **管理者設定 → 機能の管理** で「営業（CRM/SFA）」を「使う」にします（営業パックの表ができます）。営業の人を、役割グループ「営業」に入れます。
2. [GitHub の Releases](https://github.com/exceedone/exment-plugins/releases?q=ExmentCRM&expanded=true) から `ExmentCRM-<版>.zip` をダウンロードして、**管理者設定 → プラグイン** でアップロードします。ファイルを直接コピーするのではなく、zip をアップロードしてください。
3. 「機能の管理」で「営業のアプリ」を「使う」にします（初めは使わない設定です）。
4. 左のメニューの **営業・顧客 → 営業のアプリ** を開き、システムの管理者が **セットアップする** を押します。足りない列と目標の表を作り、役割グループ「営業」がアプリを使えるようにします（[くわしく](#setup-ja)）。

使える人は、営業の表の権限（役割グループ「営業」）で決まります。

## 使い方

1. **入れる**：顧客と案件を、Exment の画面で入れます。案件には、担当者・金額・確度・受注予定日を入れてください。数字はこれをもとに出ます。
2. **進める**：「パイプライン」で、案件のカードを次の段階へ動かします。
3. **残す**：案件のページで、訪問や電話を「活動を足す」で残します。見積と契約も、ここから作れます。
4. **毎朝見る**：「今日の訪問とフォロー」で、今日の予定と、連絡する案件を見ます。
5. **ふり返る**：「予実」で、目標と受注をくらべます。CSV にも書き出せます。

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

<!-- photo: crm-pipeline-ja.png : パイプライン -->

## 案件のページ

- パイプラインとホームから、案件をクリックすると開きます。
- 上に案件の要点を出します（段階・金額・確度・受注予定日か受注日・次のアクション日・顧客・担当者）。そこから段階も変えられます（パイプラインと同じ窓）。
- **タイムライン**: 活動・コメント・段階の変更（event のプラグインが残したコメント）・見積・契約を、新しい順に 1 本にならべます。
- **活動を足す**: 種類・日時・状態・件名・メモを入れます。状態をえらばないと、日時が先なら「予定」、すぎていれば「済み」になります。顧客と担当者（自分）は自動で入ります。
- 右に、その案件の見積（有効期限・合計）と契約（期間・自動更新・金額）の一覧を出します。「見積を作る」「契約を作る」は、案件・顧客・件名（契約は金額も）が入った Exment の作る画面を開きます。保存するまで何もできません。
  - これは Exment 7.3 のコピーの設定（作る画面でのコピー）を使います。セットアップが「案件 → 見積」「案件 → 契約」の 2 つを 1 回だけ作ります。案件の画面と、見積・契約の作る画面にも、そのボタンが出ます。管理者は、ほかのコピーの設定と同じように、変えたり消したりできます（消すと、何も入っていない作る画面が開きます）。
- 出すのは、その人が見られる行だけです。活動を足せるのは、活動の表に書く権限がある人だけです。

<!-- photo: crm-deal-ja.png : 案件のページ（タイムライン・見積・契約） -->

## 今日の訪問とフォロー

- 今日の活動（まだのもの・済んだもの）と、7 日先までの予定を出します。「済みにする」で、活動の状態が「済み」になります。
- 「フォローする案件」に、次のアクションの日が今日か、すぎている案件を出します。「明日」「1 週間後」「次の月曜」で、その日を変えられます。
- 次のアクションが決まっていない進行中の案件も、受注予定日の近いものから 20 件まで出します。
- 済みにする・日を変えるは、その行を変える権限がある人だけができます。

## 予実

- 担当者ごと・組織ごと・月ごとに、目標・受注・達成率・見込み（確度をかけた額）・目標との差を出します。数え方は、ホームと同じです。
- 目標は、表「営業の目標」に入れます（月・担当者か組織・金額）。
- 「CSV に書き出す」で、画面と同じ数字を書き出せます。書き出したことは、Exment の操作ログに残ります。

<!-- photo: crm-actuals-ja.png : 予実（担当者ごと・組織ごと・月ごと） -->

## できないこと・注意

- 営業パックの表が無いと使えません。
- 段階（問い合わせ・提案・見積・受注・失注）と、確度の重み（A 80%・B 50%・C 20%）は、このアプリの画面では変えられません。
- メールの送信や、Google・Microsoft 365 の予定表との連携はありません。
- フォローの期限が来ても、メールは送りません。ホームか「今日の訪問とフォロー」で見てください。
- 数字は、その人が見られるデータだけで数えるので、人によってちがうことがあります。
- パイプラインは、進行中・受注・失注のそれぞれ 3,000 件まで、ホームと予実は、進行中と受注のそれぞれ 5,000 件までで計算します。

<a id="setup-ja"></a>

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
- In development (not released yet).

<!-- photo: crm-home-en.png : the home (tiles, chart, to do today) -->

## Installing (an administrator)

1. In **Admin settings → Feature management**, turn on "Sales (CRM / SFA)" (it makes the tables of the sales pack), and put your sales people in the role group "Sales".
2. Download `ExmentCRM-<version>.zip` from the [releases on GitHub](https://github.com/exceedone/exment-plugins/releases?q=ExmentCRM&expanded=true) and upload it in **Admin settings → Plugins**. Upload the zip; do not copy the files.
3. Turn on "Sales app" in Feature management (off at first).
4. Open **Sales & customers → Sales app** in the left menu; a system administrator presses **Set up**. It adds the missing columns and the table of targets, and lets the role group "Sales" use the app ([details](#setup-en)).

Who may use it is decided by the permissions of the sales tables (the role group "Sales").

## How to use it

1. **Enter**: add customers and deals on Exment's screens. Give each deal an owner, an amount, a probability and an expected close date: the numbers are made from them.
2. **Move**: on "Pipeline", move the card of a deal to its next stage.
3. **Record**: on the page of a deal, add visits and calls as activities. Quotes and contracts are made from there too.
4. **Every morning**: "Today's visits and follow-ups" shows today's activities and the deals to contact.
5. **Look back**: "Target and actual" compares the targets with what was won, and exports a CSV.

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

<!-- photo: crm-pipeline-en.png : the pipeline -->

## The page of a deal

- It opens when you click a deal on the pipeline or the home.
- At the top: the stage, the amount, the probability, the expected close date (won: the won date), the next action date, the customer and the owner. The stage can be changed there too (the same dialogs as the pipeline).
- **Timeline**: the activities, the comments, the changes of stage (the comments the event plugin wrote), the quotes and the contracts in one list, newest first.
- **Add an activity**: type, date and time, status, subject and note. Without a status, a moment to come is planned and a past one is done. The customer and the owner (you) are filled in.
- On the right: the quotes (valid until, total) and the contracts (term, auto renewal, amount) of the deal. "New quote" and "New contract" open Exment's form to make one with the deal, the customer and the title (a contract: the amount too) in it. Nothing is saved until you save.
  - This uses Exment 7.3's copy settings (the copy on the new-record form). The setup makes two, deal → quote and deal → contract, once. Their buttons also show on Exment's deal screen and on the new-record forms of quotes and contracts. An administrator can change or remove them like any copy setting (removed: the empty form opens).
- Only the rows the person may see are shown. Only a person who may write activities can add one.

<!-- photo: crm-deal-en.png : the page of a deal (timeline, quotes, contracts) -->

## Today's visits and follow-ups

- The activities of today (still to do, and done) and those of the next 7 days. "Mark as done" makes an activity done.
- "Deals to follow up": the deals whose next action date is today or past. Move the date to tomorrow, a week later or next Monday.
- Open deals without a next action are listed too, the nearest expected close date first (up to 20).
- Only a person who may edit the row can mark it done or move its date.

## Target and actual

- By person, by organization and by month: the target, won, the rate, the forecast (weighted by probability) and the gap to the target, counted as on the home.
- Enter the targets in the table "Sales targets" (month, owner or organization, amount).
- "Download CSV" exports the same numbers; each export is written to Exment's operation log.

<!-- photo: crm-actuals-en.png : target and actual (by person, organization and month) -->

## Limits and notes

- It needs the tables of the sales pack.
- The stages (lead, proposal, quote, won, lost) and the weights of the probabilities (A 80%, B 50%, C 20%) cannot be changed on the screens of this app.
- It sends no mail to customers and is not connected to the calendars of Google or Microsoft 365.
- No mail is sent when a follow-up is due. Look at the home or "Today's visits and follow-ups".
- The numbers count only the data the person may see, so they can differ from person to person.
- The pipeline handles up to 3,000 deals each of open, won and lost; the home and "Target and actual" up to 5,000 each of open and won.

<a id="setup-en"></a>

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
