<?php

namespace App\Plugins\ExmentMisoca;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\SyncConnection;
use Exceedone\Exment\Model\SyncMapping;
use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * Exment Plugin Misoca: the Misoca connector of Exment's data sync (7.3), and a page to connect
 * a connection to Misoca (OAuth 2.0), to make the import mappings, and to check the contacts that
 * might be customers already there.
 *
 * Exment builds the class of a page plugin on every request (the data sync asks for it in a
 * worker and in a command too): this is where the connector is registered.
 */
class Plugin extends PluginPageBase
{
    /** the key of the OAuth state in the session */
    const SESSION = 'exment_misoca_oauth';

    /** how long a state is good for (seconds) */
    const STATE_SECONDS = 600;

    /**
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);
        static::registerConnector();
    }

    public static function hasSync(): bool
    {
        return interface_exists('\Exceedone\Exment\Services\Sync\SyncConnector') && interface_exists('\Exceedone\Exment\Services\Sync\SyncWriter')
            && class_exists('\Exceedone\Exment\Services\Sync\SyncConnectors');
    }

    /** Whether the data sync connects with OAuth itself (Exment 7.3.1: SyncOAuth). */
    public static function syncHasOAuth(): bool
    {
        return interface_exists('\Exceedone\Exment\Services\Sync\SyncOAuth');
    }

    public static function registerConnector(): void
    {
        if (!static::hasSync()) {
            return;
        }
        // the classes that implement the interfaces of Exment 7.3: loaded only here
        require_once __DIR__ . '/Lang.php';
        require_once __DIR__ . '/State.php';
        require_once __DIR__ . '/MisocaException.php';
        require_once __DIR__ . '/MisocaApi.php';
        require_once __DIR__ . '/Mapper.php';
        require_once __DIR__ . '/MisocaConnector.php';
        // the data sync of Exment 7.3.1 runs OAuth itself: the connector with SyncOAuth
        if (static::syncHasOAuth()) {
            require_once __DIR__ . '/MisocaOAuthConnector.php';
            // and sends records to Misoca when the data sync has the export (SyncExporter)
            if (interface_exists('\\Exceedone\\Exment\\Services\\Sync\\SyncExporter')) {
                require_once __DIR__ . '/EncryptedSent.php';
                require_once __DIR__ . '/MisocaExportConnector.php';
                \Exceedone\Exment\Services\Sync\SyncConnectors::register(new MisocaExportConnector());
                return;
            }
            \Exceedone\Exment\Services\Sync\SyncConnectors::register(new MisocaOAuthConnector());
            return;
        }
        \Exceedone\Exment\Services\Sync\SyncConnectors::register(new MisocaConnector());
    }

    public function index()
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        $ready = static::hasSync() && \Exceedone\Exment\Services\Sync\SyncEngine::enabled();
        $connections = [];
        if ($ready) {
            foreach (SyncConnection::query()->where('connector', MisocaConnector::KEY)->orderBy('id')->get() as $connection) {
                $pending = State::pending((int) $connection->id);
                $connections[] = [
                    'model' => $connection,
                    'hasSecrets' => $connection->hasSecret('client_id') && $connection->hasSecret('client_secret'),
                    'connected' => $connection->hasSecret('access_token'),
                    // the plugin's own flow writes connected_at; Exment's (7.3.1 and later) oauth_connected_at
                    'connectedAt' => strval($connection->settings['connected_at'] ?? $connection->settings['oauth_connected_at'] ?? ''),
                    'mappings' => SyncMapping::query()->where('sync_connection_id', $connection->id)->count(),
                    'pending' => $pending,
                ];
            }
        }

        return view('exment_' . snake_case(State::PLUGIN_NAME) . '::index', [
            'hasSync' => static::hasSync(),
            'ready' => $ready,
            'packReady' => CustomTable::getEloquent('sales_invoice') !== null,
            'connections' => $connections,
            // Exment 7.3.1: the data sync connects it, and Misoca comes back to its callback
            'callbackUrl' => static::syncHasOAuth() ? admin_urls('sync', 'oauth', 'callback', MisocaConnector::KEY) : $this->url('oauth', 'callback'),
            'coreOAuth' => static::syncHasOAuth(),
            'syncUrl' => admin_url('sync'),
            'plugin' => $this,
            'ok' => session('misoca_ok'),
            'error' => session('misoca_error'),
        ]);
    }

    /**
     * To Misoca, to allow the app: a state kept in the session, checked when Misoca comes back.
     *
     * @param mixed $connection
     */
    public function oauthStart($connection)
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        $model = $this->connection($connection);
        if (isset($model) && static::syncHasOAuth()) {
            return redirect(admin_urls('sync', 'connections', $model->id, 'edit'));
        }
        $clientId = isset($model) ? $model->secret('client_id') : null;
        if (!isset($model) || !is_string($clientId) || $clientId === '' || !$model->hasSecret('client_secret')) {
            return redirect($this->url())->with('misoca_error', Lang::t('need_secrets'));
        }
        $state = bin2hex(random_bytes(20));
        session([self::SESSION => ['state' => $state, 'connection' => (int) $model->id, 'at' => time()]]);

        return redirect()->away(MisocaApi::authorizeUrl($clientId, $this->url('oauth', 'callback'), $state, MisocaConnector::$base));
    }

    /**
     * Back from Misoca: the state checked, the code exchanged for the tokens (kept encrypted).
     */
    public function oauthCallback()
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        $request = request();
        $kept = session()->pull(self::SESSION);
        $state = strval($request->query('state', ''));
        if (!is_array($kept) || !is_string($kept['state'] ?? null) || !hash_equals($kept['state'], $state)
            || time() - (int) ($kept['at'] ?? 0) > self::STATE_SECONDS) {
            return redirect($this->url())->with('misoca_error', Lang::t('oauth_state'));
        }
        if ($request->query('error') !== null) {
            return redirect($this->url())->with('misoca_error', Lang::t('oauth_denied', ['error' => mb_substr(strval($request->query('error')), 0, 100)]));
        }
        $model = $this->connection($kept['connection'] ?? null);
        $code = strval($request->query('code', ''));
        if (!isset($model) || $code === '') {
            return redirect($this->url())->with('misoca_error', Lang::t('oauth_state'));
        }
        try {
            $connector = new MisocaConnector();
            $tokens = $connector->api()->tokenFromCode(strval($model->secret('client_id')), strval($model->secret('client_secret')), $code, $this->url('oauth', 'callback'));
            MisocaConnector::keepTokens($model, $tokens);
        } catch (\Throwable $e) {
            // the message has no secret (MisocaException)
            $message = $e instanceof MisocaException ? $e->getMessage() : get_class($e);
            \Log::warning('ExmentMisoca: ' . $message);

            return redirect($this->url())->with('misoca_error', Lang::t('oauth_failed', ['message' => $message]));
        }

        return redirect($this->url())->with('misoca_ok', Lang::t('connected_ok'));
    }

    /**
     * The import mappings of a connection, in the order to run them; not scheduled (a person runs
     * a dry run first).
     *
     * @param mixed $connection
     */
    public function makeMappings($connection)
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        $model = $this->connection($connection);
        if (!isset($model)) {
            return redirect($this->url());
        }
        $made = 0;
        foreach (Mapper::ORDER as $object) {
            $definition = Mapper::OBJECTS[$object];
            $table = CustomTable::getEloquent($definition['table']);
            if (!$table instanceof CustomTable || SyncMapping::query()->where('sync_connection_id', $model->id)->where('remote_object', $object)->exists()) {
                continue;
            }
            SyncMapping::query()->create([
                'sync_connection_id' => $model->id,
                'name' => 'Misoca ' . $definition['label'],
                'remote_object' => $object,
                'remote_label' => $definition['label'],
                'custom_table_id' => $table->id,
                'direction' => SyncMapping::DIRECTION_IMPORT,
                'interval_minutes' => 1440,
                'conflict_rule' => SyncMapping::CONFLICT_REMOTE,
                'delete_rule' => SyncMapping::DELETE_MARK,
                'field_map' => [],
                'options' => ['check_deletes' => false],
                'enabled' => false,
                'cursor' => null,
                'created_user_id' => \Exment::getUserId(),
                'updated_user_id' => \Exment::getUserId(),
            ]);
            $made++;
        }

        return redirect($this->url())->with('misoca_ok', $made > 0 ? Lang::t('mappings_made', ['count' => $made]) : Lang::t('mappings_there'));
    }

    /**
     * What a person chose for the contacts waiting: a customer there, a new one, or later.
     *
     * @param mixed $connection
     */
    public function decide($connection)
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        $model = $this->connection($connection);
        if (!isset($model)) {
            return redirect($this->url());
        }
        $pending = State::pending((int) $model->id);
        $count = 0;
        foreach ((array) request()->input('decision', []) as $contactId => $choice) {
            $contactId = strval($contactId);
            $choice = strval($choice);
            if (!isset($pending[$contactId]) || $choice === '' || $choice === 'later') {
                continue;
            }
            // only "new" or one of the candidates shown
            $allowed = array_map(fn ($c) => strval($c['id']), (array) ($pending[$contactId]['candidates'] ?? []));
            if ($choice !== 'new' && !in_array($choice, $allowed, true)) {
                continue;
            }
            State::decide((int) $model->id, $contactId, $choice);
            $count++;
        }
        if ($count > 0) {
            // the contacts read again from the start: the ones decided are written next time
            MisocaConnector::rewind((int) $model->id, ['contacts']);
        }

        return redirect($this->url())->with('misoca_ok', Lang::t('pending_saved', ['count' => $count]));
    }

    public function url(string ...$parts): string
    {
        return admin_url($this->plugin->getRouteUri(...$parts));
    }

    /**
     * @param mixed $id
     */
    protected function connection($id): ?SyncConnection
    {
        if (!static::hasSync() || !is_numeric($id)) {
            return null;
        }
        $model = SyncConnection::query()->where('connector', MisocaConnector::KEY)->find((int) $id);

        return $model instanceof SyncConnection ? $model : null;
    }

    /** Only the system administrators. */
    protected function deny()
    {
        $user = \Exment::user();
        if (!isset($user) || !$user->hasPermission(Permission::SYSTEM)) {
            return response(e(Lang::t('admin_only')), 403);
        }

        return null;
    }
}
