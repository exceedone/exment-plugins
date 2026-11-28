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
- 開発中です。この版は骨組み（機能の管理の行・メニュー・セットアップ・目標の表・営業パックの列）だけです。ホーム・パイプライン・案件の詳細・今日の訪問とフォロー・予実は、次の版から入ります。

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

## テスト

```
php crm/tools/test-plugin-name.php
php crm/tools/test-schema.php
```

---

<a id="english"></a>

## What this is

The sales app on the sales pack of Exment 7.3 (customers, contacts, deals, quotes, contracts, activities). The data stays in ordinary Exment tables, so their columns, views, permissions and API work as usual.

| Folder | Plugin |
|---|---|
| [`ExmentCRM/`](ExmentCRM/) | Exment Plugin CRM（営業） — internal name `ExmentCRM`, address `/admin/plugins/exment_crm` |

- Exment 7.3.0 or later (PHP 8.2)
- In development. This version is the frame only (the row of Feature management, the menu, the setup, the table of targets, the columns of the sales pack). The home, the pipeline, the deal details, today's visits and follow-ups, and plan and results come in the next versions.

## Getting started

1. In **Admin settings → Feature management**, turn on "Sales (CRM / SFA)" (it makes the tables of the sales pack).
2. On the same page, turn on "Sales app" (off at first).
3. Open **Sales & customers → Sales app** in the left menu; a system administrator presses **Set up**.

Who may use it is decided by the permissions of the sales tables (the role group "Sales").

## What the setup does

- It makes the table "Sales targets" (`crm_target`: month, owner, organization, target amount).
- It adds the columns in the table above to the tables of the sales pack **only when a table has no column of that name** (the same names and types as the sales pack of Exment 7.3.1). A column of the same name is not changed. Running it again changes nothing.
- The names of the columns and their choices are those of Exment's sales pack in its 7 languages: the default language of the site (en when the pack does not have it), with the names in the other languages.
- The added columns go at the end of the form of their table (the quote lines: the lines block of the quote form).
- The role group "Sales" may use the app and read the targets.

## Tests

```
php crm/tools/test-plugin-name.php
php crm/tools/test-schema.php
```
