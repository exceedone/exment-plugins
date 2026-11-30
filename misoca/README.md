# Exment Plugin Misoca 取りこみ

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

Misoca の取引先・品目・見積書・請求書・納品書を、Exment の営業パックの表に取りこみます（取りこむだけです）。Exment の「データ同期」のコネクタです。つなぐ・取りこむ・dry-run・予定・記録は、データ同期の仕組みを使います。

| フォルダ | プラグイン |
|---|---|
| [`ExmentMisoca/`](ExmentMisoca/) | Exment Plugin Misoca 取りこみ — 内部名 `ExmentMisoca`・URL `/admin/plugins/exment_misoca` |

- 動く Exment：7.3.2 以上（データ同期と、営業パックの帳票の表）
- 開発中です。本物の Misoca での確かめは、まだこれからです（下の「確かめていないこと」）。

## 何をどこへ

| Misoca | Exment（営業パック） |
|---|---|
| 取引先 | 顧客 |
| 品目 | 品目 |
| 見積書 | 見積＋見積明細 |
| 請求書（ゴミ箱のもの以外、処理済みも） | 請求書＋請求明細 |
| 納品書 | 納品書＋納品明細 |
| 領収書 | 取りこめません（Misoca に API がありません） |

- 番号・日付・件名・備考は Misoca のままです。番号を入れて保存するので、Exment の番号は振られません。
- 税率は Misoca の税区分（10%・軽減 8%・8%・5%・対象外）から決めます。知らない税区分があると、記録に残します。
- 明細の金額と、帳票の小計・消費税・合計は、Exment が保存のときに計算します。Misoca の合計とちがうときは、記録に残します（取りこみは止めません）。
- 元の PDF を、帳票の添付に「Misoca_番号.pdf」で残します（同じ PDF は 2 回残しません）。
- 何回流しても重なりません（Misoca の id とのつながりを、データ同期が持ちます）。Misoca で変わったものだけを書きなおします。

## 取引先と顧客の合わせ方

- まず、Misoca の id のつながりで合わせます。
- つながりがなく、同じ名前（または登録番号）の顧客がすでにあるときは、**自動でまとめません**。「確かめてほしい取引先」としてプラグインの画面に出します。管理者は、次のどちらかを選びます。
  - **その顧客にする**：顧客の今の値はそのままです。空の欄だけ、Misoca の値で埋めます。
  - **新しい顧客にする**
- 取引先がまだ決まっていない帳票は飛ばして、記録に残します。決めたあとで流すと、取りこまれます。

## 使いはじめ

1. Misoca の画面（アプリケーション）で、アプリを登録します。コールバック URL は `{サイト}/plugins/exment_misoca/oauth/callback` です。管理画面のアドレスに頭（`/admin` など）があるサイトでは、その頭を付けます。プラグインの画面に、そのサイトの URL が出ます。
2. Exment の **データ同期** で、つなぎ先「Misoca」の接続を作り、アプリケーション ID とシークレットを入れます。暗号にして保存され、あとで画面にもログにも出ません。
3. プラグインの画面で「Misoca とつなぐ」を押して、Misoca の画面で許可します（読むだけの許可です）。トークンは 1 日で切れますが、リフレッシュトークンで取りなおします。取りなおせないときは「つなぎなおす」を押します。
4. 「取りこみの対応を作る」を押します。取引先・品目・見積書・請求書・納品書の 5 つができます。予定では動かない設定です。
5. データ同期の画面で、**まず「試す（dry-run）」** をします。作る・直す・変わらない・飛ばすの件数を見てから、取りこみます。取引先、品目、帳票の順に流してください。

## 安全

- コールバックは、ログインしているシステムの管理者だけが使えます。Misoca に送った state と、戻ってきた state が同じかを確かめます（10 分まで）。
- アプリケーション ID・シークレット・トークンは、データ同期が暗号にして保存します。例外の文やログには出しません。
- Misoca には、読むだけ（scope `read`）の許可を求めます。Misoca が 429（呼びすぎ）を返したら待ちます。1 分に 30 回までにしています。

## 確かめていないこと（本物の Misoca で 1 回）

- 取引先の項目の名前：文書にすべては出ていないので、いくつかの名前を順に見ています。
- 帳票の状態（0/1）の意味：はじめは Exment の状態に当てはめていません。
- Misoca の端数の扱いと、Exment の計算が合うか。

## テスト

本物の Misoca には、どのテストもつなぎません（にせの Misoca `https://misoca.invalid`）。

```
php misoca/tools/test-misoca-api.php   # 許可の URL・トークン・ページ送り・429・PDF・秘密が文に出ないこと
php misoca/tools/test-mapper.php       # 取引先・品目・帳票と明細・税区分・合計・名前の比べ方
```

---

<a id="english"></a>

## What this is

It imports Misoca's contacts, dealing items, estimates, invoices and delivery slips into the tables of Exment's sales pack. It only imports. It is a connector of Exment's data sync, which does the connecting, importing, dry run, schedule and records.

- Exment 7.3.2 or later (the data sync and the tables of the documents of the sales pack).
- Contacts are matched by their link to Misoca only. A contact with a customer of the same name or registration number already there waits for an administrator on the page of the plugin. Nothing is merged by the name alone.
- Misoca's numbers and dates are kept. The PDF of Misoca is kept as an attachment. A total of Misoca that differs from Exment's computation is reported, and the import goes on.
- The callback is `{site}/plugins/exment_misoca/oauth/callback`. It is for logged-in system administrators only, and the state is checked. The secrets and tokens are kept encrypted and never written to a message or a log.
- No test reaches the real Misoca: they use a fake at `https://misoca.invalid`.
