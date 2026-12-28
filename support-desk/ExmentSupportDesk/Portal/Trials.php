<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

use App\Plugins\ExmentSupportDesk\EncryptedText;
use App\Plugins\ExmentSupportDesk\Its;
use App\Plugins\ExmentSupportDesk\Tickets;
use Carbon\Carbon;
use Exceedone\Exment\Model\CustomValue;
use Illuminate\Support\Facades\Cache;

/**
 * The trial keys. How a key is made is not here (this plugin is public): another plugin binds an
 * object with
 *
 *     issue(string $productCode, string $edition, \Carbon\Carbon $expiresOn): string
 *
 * as Trials::ISSUER in the container. Without one, or when it fails, the application waits
 * for an agent.
 */
class Trials
{
    const ISSUER = 'exment_support_desk.trial_key_issuer';

    const ISSUED = 'issued';
    const WAITING = 'waiting';
    const REPEATED = 'repeated';

    public static function issuerReady(): bool
    {
        return app()->bound(static::ISSUER);
    }

    /** One month from the day of the application; the end of the month when it has no such day. */
    public static function expiry(?Carbon $from = null): Carbon
    {
        return ($from ? $from->copy() : Carbon::today())->startOfDay()->addMonthNoOverflow();
    }

    /**
     * Issue the key of an application whose address was proven. Once for a company and a product
     * (see Company: the domain of the address, or the address itself for free mail).
     */
    public static function issue(CustomValue $row): string
    {
        $email = Its::normalizeEmail(array_get($row->value, 'email'));
        $productId = strval(array_get($row->value, 'product'));

        $company = Company::of($email);

        return Cache::lock('sd_trial_' . sha1($company . '|' . $productId), 60)->block(20, function () use ($row, $company, $productId) {
            $row = Store::find(Its::T_LICENSE, $row->id) ?? $row;
            if (array_get($row->value, 'status') === 'issued') {
                return static::ISSUED;
            }
            if (array_get($row->value, 'status') === 'waiting') {
                return static::WAITING;
            }
            $earlier = Store::query(Its::T_LICENSE)->where(Its::key(Its::T_LICENSE, 'email'), 'like', '%' . addcslashes($company, '%_\\'))->where(Its::key(Its::T_LICENSE, 'kind'), 'trial')
                ->whereIn(Its::key(Its::T_LICENSE, 'status'), ['issued', 'waiting'])->where('id', '<>', $row->id)->get()
                ->contains(function ($other) use ($company, $productId) {
                    return strval(array_get($other->value, 'product')) === $productId
                        && Company::of(Its::normalizeEmail(array_get($other->value, 'email'))) === $company;
                });
            $product = Store::find(Its::T_PRODUCT, $productId);
            if ($earlier) {
                Store::update($row, ['ticket' => static::ticket($row, $product, static::REPEATED)->id]);

                return static::REPEATED;
            }

            if (static::make($row, $product)) {
                $row = Store::find(Its::T_LICENSE, $row->id) ?? $row;
                Store::update($row, ['ticket' => static::ticket($row, $product, static::ISSUED)->id]);

                return static::ISSUED;
            }
            Store::update($row, ['status' => 'waiting', 'ticket' => static::ticket($row, $product, static::WAITING)->id]);

            return static::WAITING;
        });
    }

    /** An agent tries again; the month counts from today. */
    public static function retry(CustomValue $row): bool
    {
        return Cache::lock('sd_trial_retry_' . $row->id, 60)->block(20, function () use ($row) {
            $row = Store::find(Its::T_LICENSE, $row->id) ?? $row;

            return array_get($row->value, 'status') === 'issued' || static::make($row, Store::find(Its::T_PRODUCT, array_get($row->value, 'product')));
        });
    }

    /** Ask the issuer for the key and write it. */
    protected static function make(CustomValue $row, ?CustomValue $product): bool
    {
        if (!isset($product) || !static::issuerReady()) {
            return false;
        }
        $expires = static::expiry();
        try {
            $key = strval(app(static::ISSUER)->issue(strval(array_get($product->value, 'code')), strval(array_get($row->value, 'edition')), $expires));
        } catch (\Throwable $e) {
            \Log::error('ExmentSupportDesk trial key was not issued: ' . $e->getMessage());
            $key = '';
        }
        if ($key === '') {
            return false;
        }
        Store::withNumber(Its::T_LICENSE, 'license_no', 'L', function (string $no) use ($row, $key, $expires) {
            Store::update($row, ['license_no' => $no, 'status' => 'issued', 'license_key' => $key,
                'issued_on' => Carbon::today()->format('Y-m-d'), 'expires_on' => $expires->format('Y-m-d')]);
        });

        return true;
    }

    /** The ticket of an application. The key itself is never in it. $result: ISSUED | REPEATED | WAITING */
    protected static function ticket(CustomValue $row, ?CustomValue $product, string $result): CustomValue
    {
        $lead = [
            static::ISSUED => 'トライアルキーの申請です。キーとライセンス証書を自動で発行しました（証書番号: ' . array_get($row->value, 'license_no') . '、有効期限: ' . substr(strval(array_get($row->value, 'expires_on')), 0, 10) . '）。',
            static::REPEATED => 'トライアルキーの申請です。同じ会社がこの製品をすでに申し込んでいるため、キーは発行していません。お客様の画面にも表示しました。',
            static::WAITING => 'トライアルキーの申請です。キーを自動で発行できなかったため、担当者の対応が必要です。',
        ][$result];
        $name = isset($product) ? strval(array_get($product->value, 'name')) : '';
        $body = $lead . "\n\n製品: " . trim($name . ' ' . array_get($row->value, 'edition'))
            . "\n会社名: " . array_get(EncryptedText::into($row, Its::table(Its::T_TICKET), 'description'), 'company');

        $values = ['subject' => 'トライアルキーの申請: ' . $name, 'description' => $body, 'channel' => 'form',
            'requester_name' => array_get($row->value, 'person'), 'requester_email' => array_get($row->value, 'email'),
            'category' => Store::box('trial')];

        return $result === static::WAITING ? Tickets::create($values, ['body' => $body]) : Tickets::createDone($values, ['body' => $body]);
    }
}
