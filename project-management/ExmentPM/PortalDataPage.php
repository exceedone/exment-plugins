<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Exment's data page of an issue, a project or a wiki page opens the portal.
 *
 * Exment's search, a link pasted in a chat or a bookmark opens the plain data
 * page (/data/pm_issue/3004). When the portal shows the record
 * (PortalDefinition::portalRecordUrl(), the same address a notification
 * opens), the data page sends the reader there instead: the issue at its
 * project's page with #issue-<key>.
 *
 * Exment's own screens of the record stay as they were:
 * - ?raw=1 on the address shows the data page;
 * - a page reached from the table's own data pages (its list, the record's
 *   edit form after a save, its history) stays;
 * - a popup (modal), a frame (the portal's edit form opens in one), and an
 *   ajax request other than Exment's page loading (pjax) stay.
 * Nobody is sent where they could not go: only a reader who may open the
 * portal and the project is sent.
 *
 * Called on the plugin's "loading" event (PluginEvent).
 */
class PortalDataPage
{
    /** The query that keeps Exment's data page. */
    const RAW_KEY = 'raw';

    /** Sec-Fetch-Dest of a request that fills a frame, not the window. */
    const FRAME_DESTS = ['iframe', 'frame', 'embed', 'object'];

    /**
     * Send the reader of a data page to the portal, when it shows the record.
     *
     * @param CustomValue|null $custom_value
     * @param mixed $pageType the event's page_type
     * @param mixed $isModal the event's is_modal
     * @throws HttpResponseException the redirect
     */
    public static function redirectShow($custom_value, $pageType, $isModal): void
    {
        if (!$custom_value instanceof CustomValue || !isset($custom_value->custom_table)) {
            return;
        }
        $request = request();
        $table = strval($custom_value->custom_table->table_name);
        $stays = static::stays([
            'page_type' => strval($pageType),
            'modal' => boolval($isModal) || boolval($request->query('modal')),
            'method' => $request->method(),
            'raw' => $request->query(static::RAW_KEY),
            'ajax' => $request->ajax() && !$request->pjax(),
            'json' => $request->wantsJson(),
            'dest' => strval($request->header('Sec-Fetch-Dest', '')),
            'referer' => strval($request->headers->get('referer', '')),
            'data_path' => strval(parse_url(admin_url('data', [$table]), PHP_URL_PATH)),
            'host' => $request->getHttpHost(),
        ]);
        if ($stays) {
            return;
        }

        $url = static::portalUrl($custom_value);
        if (!isset($url)) {
            return;
        }

        throw new HttpResponseException(redirect($url));
    }

    /**
     * Whether the data page stays, from the request alone. Without Exment.
     *
     * @param array<string, mixed> $r page_type, modal, method, raw, ajax, json, dest,
     *        referer, data_path (the path of the table's data list),
     *        host (this site's host[:port])
     */
    public static function stays(array $r): bool
    {
        if (strval($r['page_type'] ?? '') !== 'show') {
            return true;
        }
        if (!empty($r['modal']) || !empty($r['ajax']) || !empty($r['json'])) {
            return true;
        }
        if (strtoupper(strval($r['method'] ?? 'GET')) !== 'GET') {
            return true;
        }
        $raw = $r['raw'] ?? null;
        if (is_scalar($raw) && !in_array(strtolower(trim(strval($raw))), ['', '0', 'false'], true)) {
            return true;
        }
        if (in_array(strtolower(strval($r['dest'] ?? '')), static::FRAME_DESTS, true)) {
            return true;
        }

        $referer = strval($r['referer'] ?? '');
        $host = strval($r['host'] ?? '');

        return static::fromOwnPages($referer, strval($r['data_path'] ?? ''), $host);
    }

    /**
     * Whether the referer is a page on this site under $basePath: the table's
     * data pages (its list, a record's page, its edit form, its history, its
     * create form).
     */
    public static function fromOwnPages(string $referer, string $basePath, string $host): bool
    {
        $basePath = rtrim($basePath, '/');
        if ($referer === '' || $basePath === '') {
            return false;
        }
        $parts = parse_url($referer);
        if (!is_array($parts)) {
            return false;
        }
        $refHost = strtolower(strval($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : ''));
        if ($host !== '' && $refHost !== '' && $refHost !== strtolower($host)) {
            return false;
        }
        $path = rtrim(strval($parts['path'] ?? ''), '/');

        return $path === $basePath || strpos($path . '/', $basePath . '/') === 0;
    }

    /**
     * The portal's address of the record, when the reader may open it there.
     *
     * @param CustomValue $custom_value
     */
    protected static function portalUrl($custom_value): ?string
    {
        $user = \Exment::user();
        if (!PortalMyInsights::canOpen($user)) {
            return null;
        }
        $project = static::projectOf($custom_value);
        if (!isset($project) || $project->enableAccess() !== true) {
            return null;
        }
        $url = PortalDefinition::portalRecordUrl($custom_value);

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * The project a record of the portal belongs to (a project is its own),
     * read with the reader's permissions; null for any other record.
     *
     * @param CustomValue $custom_value
     * @return CustomValue|null
     */
    protected static function projectOf($custom_value)
    {
        $def = PortalDefinition::config();
        $projectTable = strval(array_get($def, 'project_table'));
        $table = strval($custom_value->custom_table->table_name);
        if ($projectTable === '') {
            return null;
        }
        if ($table === $projectTable) {
            return $custom_value;
        }
        if (!in_array($table, [strval(array_get($def, 'issue_table')), strval(array_get($def, 'wiki_table'))], true)) {
            return null;
        }
        if ($custom_value->parent_type !== $projectTable || is_nullorempty($custom_value->parent_id)) {
            return null;
        }
        $projects = CustomTable::getEloquent($projectTable);

        return isset($projects) ? $projects->getValueModel()->find($custom_value->parent_id) : null;
    }
}
