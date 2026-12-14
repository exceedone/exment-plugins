# Exment Plugin GA（総務）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

総務のアプリです。契約書・文書の期限、点検の予定、資産の保守の期限を 1 つのホームで見られるようにします。ほかのアプリ（資産の管理・サポートデスク・グループウェア）への入口もあります。データは Exment のふつうのテーブルのままです。

| フォルダ | プラグイン |
|---|---|
| [`ExmentGA/`](ExmentGA/) | Exment Plugin GA（総務） — 内部名 `ExmentGA`・URL `/admin/plugins/exment_ga` |

- 動く Exment: 7.3.0 以上（PHP 8.2）。契約書・文書と点検の予定は、Exment 7.4 の同梱のテンプレート「総務パック」の表です。7.3 では、ある表（資産の保守など）だけを出します。
- 開発中です。

## ホーム

- 契約書・文書の終わりの日が 90 日以内のもの（終了したものは除く）、点検の予定が 30 日以内のもの、資産の保守の日が 30 日以内のもの（ExmentAssets の「次の保守の日」の列があるとき）。過ぎたものを先に、あと何日・何日過ぎを出します。
- 数字のタイルと、各表への入口。
- どの表も、その人が見られる行だけを出します。総務パックでは、総務は全部を、社員は自分が担当のものだけを見ます。

## 使いはじめる

1. （7.4 から）テンプレートの「総務パック」を入れ、総務の人を「総務」、社員を「社員」の役割グループに入れます。
2. このプラグインを入れて、管理者設定の「機能の管理」で「総務のアプリ」をオンにします（はじめはオフ）。
3. 管理者がアプリのホームを開くと、まだ権限のないパックの役割グループと「これらの役割グループに権限を付ける」ボタンが出ます（管理者だけ）。押して確かめると権限が付き、操作ログに残ります。

## 言葉

日本語・英語・ドイツ語・スペイン語・韓国語・ベトナム語・中国語（簡体）。

## Unreleased

- はじめての版（ホーム：契約書・文書・点検・資産の保守の期限、ほかのアプリへの入口、権限のボタン、機能の管理の行、メニュー）。

## 試す

```
php ga/tools/test-deadlines.php   # 期限の決まり（Exment なし）
php ga/tools/test-words.php       # 画面の言葉が 7 つの言語にそろっているか
```

---

<a id="english"></a>

## What it is

The general affairs app: the deadlines of contracts and documents, inspections and asset maintenance on one home, with ways to the other apps (assets, support desk, groupware). The data stays in ordinary Exment tables.

| Folder | Plugin |
|---|---|
| [`ExmentGA/`](ExmentGA/) | Exment Plugin GA — plugin name `ExmentGA`, URL `/admin/plugins/exment_ga` |

- Needs Exment 7.3.0 or later (PHP 8.2). Contracts, documents and inspections are the tables of the bundled template "General affairs pack" of Exment 7.4; on 7.3 the home shows the tables that are there (such as asset maintenance).
- In development.

## Home

- Contracts and documents ending within 90 days (not ended ones), inspections within 30 days, and asset maintenance within 30 days (when ExmentAssets' column "Next maintenance" is there). Late ones first, with the days left or past.
- Tiles, and the ways to each table.
- Every table shows only the rows the person may see. In the general affairs pack, general affairs sees everything and staff see what they are in charge of.

## Getting started

1. (From 7.4) install the template "General affairs pack"; put general affairs in the role group "General affairs" and staff in "Staff".
2. Install this plugin and turn on "General affairs app" in Admin setting → Feature management (off at first).
3. On the app's home, administrators see the role groups of the pack without the permission, with a button that gives it after a confirmation (written in the operation log).

## Languages

Japanese, English, German, Spanish, Korean, Vietnamese and Chinese (Simplified).

## Unreleased

- The first version (home with the deadlines of contracts, documents, inspections and asset maintenance; ways to the other apps; the permission button; the row in Feature management; the menu).

## Tests

```
php ga/tools/test-deadlines.php   # the rules of the deadlines (no Exment)
php ga/tools/test-words.php       # the words of the screens in the 7 languages
```
