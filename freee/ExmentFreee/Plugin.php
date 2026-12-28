<?php

namespace App\Plugins\ExmentFreee;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\SyncConnection;
use Exceedone\Exment\Model\SyncMapping;
use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The page of ExmentFreee: what to do to connect freee 会計 (the app of freee, the connection of
 * the data sync, its callback), and the mappings made in one go. The connector itself is
 * registered for the data sync of Exment 7.3.1 (OAuth, reviews, export); on an older Exment the
 * page only says it needs that version.
 */
class Plugin extends PluginPageBase
{
    public function __construct($plugin)
    {
        parent::__construct($plugin);
        static::registerConnector();
    }

    /** The data sync of Exment 7.3.1: OAuth, the reviews and the export. */
    public static function hasSync(): bool
    {
        return interface_exists('\Exceedone\Exment\Services\Sync\SyncConnector') && interface_exists('\Exceedone\Exment\Services\Sync\SyncWriter')
            && interface_exists('\Exceedone\Exment\Services\Sync\SyncOAuth') && interface_exists('\Exceedone\Exment\Services\Sync\SyncExporter')
            && class_exists('\Exceedone\Exment\Model\SyncReview') && class_exists('\Exceedone\Exment\Services\Sync\SyncConnectors');
    }

    public static function registerConnector(): void
    {
        if (!static::hasSync()) {
            return;
        }
        require_once __DIR__ . '/Lang.php';
        require_once __DIR__ . '/FreeeException.php';
        require_once __DIR__ . '/FreeeApi.php';
        require_once __DIR__ . '/Mapper.php';
        require_once __DIR__ . '/EncryptedSent.php';
        require_once __DIR__ . '/FreeeConnector.php';
        \Exceedone\Exment\Services\Sync\SyncConnectors::register(new FreeeConnector());
    }

    public function url(string ...$parts): string
    {
        return admin_url($this->plugin->getRouteUri(...$parts));
    }

    /** System administrators only. */
    protected function deny()
    {
        $user = \Exment::user();
        if (!isset($user) || !$user->isAdministrator()) {
            return response(Lang::t('deny'), 403);
        }
        return null;
    }

    public function index()
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        $connections = static::hasSync() ? SyncConnection::query()->where('connector', FreeeConnector::KEY)->orderBy('id')->get() : collect();
        return view('exment_' . snake_case('ExmentFreee') . '::index', [
            'hasSync' => static::hasSync(),
            'packReady' => CustomTable::getEloquent('sales_invoice') !== null,
            'connections' => $connections,
            'callbackUrl' => admin_urls('sync', 'oauth', 'callback', 'freee'),
            'plugin' => $this,
            'ok' => session('freee_ok'),
        ]);
    }

    public function makeMappings($connection)
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        /** @var SyncConnection|null $model */
        $model = static::hasSync() ? SyncConnection::query()->where('connector', FreeeConnector::KEY)->find((int) $connection) : null;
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
                'name' => 'freee ' . $definition['label'],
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
        return redirect($this->url())->with('freee_ok', $made > 0 ? Lang::t('mappings_made', ['count' => $made]) : Lang::t('mappings_there'));
    }
}
