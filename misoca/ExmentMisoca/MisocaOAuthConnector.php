<?php

namespace App\Plugins\ExmentMisoca;

use Exceedone\Exment\Model\SyncConnection;
use Exceedone\Exment\Services\Sync\SyncOAuth;

/**
 * The Misoca connector on an Exment whose data sync runs OAuth 2.0 itself (SyncOAuth, 7.3.1 and
 * later): the screen of the connection connects it, and Misoca comes back to
 * {site}/sync/oauth/callback/misoca. Loaded only on such an Exment (Plugin::registerConnector); an
 * older one keeps the page of the plugin for it (MisocaConnector alone).
 */
class MisocaOAuthConnector extends MisocaConnector implements SyncOAuth
{
    public function oauthScopes(SyncConnection $connection): array
    {
        // read only first; read and write when the documents are sent to Misoca too
        return ['read' => Lang::t('scope_read'), 'write' => Lang::t('scope_write')];
    }

    public function oauthAuthorizeUrl(SyncConnection $connection, string $redirectUri, string $state, array $scopes): string
    {
        $clientId = strval($connection->secret('client_id'));
        // "write" alone would not read: Misoca takes them together ("read write")
        $scope = in_array('write', $scopes, true) ? 'read write' : 'read';

        return MisocaApi::authorizeUrl($clientId, $redirectUri, $state, static::$base, $scope);
    }

    public function oauthExchange(SyncConnection $connection, string $code, string $redirectUri): ?string
    {
        $clientId = $connection->secret('client_id');
        $clientSecret = $connection->secret('client_secret');
        if (!is_string($clientId) || $clientId === '' || !is_string($clientSecret) || $clientSecret === '') {
            return Lang::t('need_secrets');
        }
        try {
            static::keepTokens($connection, $this->api()->tokenFromCode($clientId, $clientSecret, $code, $redirectUri));
        } catch (MisocaException $e) {
            // its message has no secret
            return $e->getMessage();
        }

        return null;
    }
}
