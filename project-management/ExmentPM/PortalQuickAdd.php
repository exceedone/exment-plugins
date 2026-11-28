<?php

namespace App\Plugins\ExmentPM;

use Illuminate\Support\Facades\Log;

/**
 * Quick add, Today / Upcoming and the inbox (items 1 to 3): one feature of Exment's
 * Feature management, off at first (「プロジェクト管理：クイック追加・今日・受信箱」).
 *
 *   - quick add: one line in plain words read into a new issue (QuickAddParser), from the top
 *     bar of every portal page or the key q; a repeat in it (QuickAddRepeat) is saved as the
 *     issue's own recurrence or as a recurring schedule of the project, never a rule of its own
 *   - keys: ? lists the keys of the portal; g t / g u / g i go to 今日 / 近日 / 受信箱
 *   - 今日 / 近日: the user's own open issues due today and before (today), or in the next
 *     7 days by day (upcoming); an issue dragged to another day gets that due date
 *   - 受信箱: the issues the quick add filed with no project named, in a project of the user's
 *     own (PortalInbox), moved to a real project later
 *
 * Who may use it can be narrowed to role groups in Feature management. Without Feature
 * management (an older Exment) it is never on. Its pages are its endpoints, so a URL typed in
 * while it is off is refused by Exment as well as by the portal.
 */
class PortalQuickAdd
{
    const FEATURE = 'exment_pm.quick_add';
    const FEATURES = 'Exceedone\Exment\Services\Features';

    /** The pages and the calls of the feature, after the plugin's address. */
    const ENDPOINTS = ['today', 'upcoming', 'inbox', 'quick'];

    /** Days the upcoming view shows, today included. */
    const UPCOMING_DAYS = 7;

    /** Issues a view lists at most (the oldest overdue ones first are cut). */
    const VIEW_LIMIT = 200;

    /** The longest line the quick add reads. */
    const MAX_TEXT = 500;

    /** @param \Exceedone\Exment\Model\Plugin|null $plugin the plugin row (PluginPage) */
    public static function registerFeature($plugin = null): void
    {
        if (!class_exists(static::FEATURES)) {
            return;
        }
        try {
            $endpoints = [];
            $plugin = $plugin ?? PortalDefinition::plugin();
            if ($plugin !== null && method_exists($plugin, 'getRouteUri')) {
                foreach (static::ENDPOINTS as $e) {
                    $endpoints[] = $plugin->getRouteUri($e);
                }
            }
            call_user_func([static::FEATURES, 'register'], static::FEATURE, [
                'label' => strval(PortalDefinition::trans('quick.feature')),
                'description' => strval(PortalDefinition::trans('quick.feature_help')),
                'endpoints' => $endpoints,
            ]);
        } catch (\Throwable $e) {
            Log::warning('ExmentPM could not register the quick add feature: ' . $e->getMessage());
        }
    }

    /** Whether the login user may use it: on, and for them (Feature management). */
    public static function allowed(): bool
    {
        if (!class_exists(static::FEATURES)) {
            return false;
        }
        try {
            return boolval(call_user_func([static::FEATURES, 'allowed'], static::FEATURE));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** The addresses the top bar needs, or null when the user may not use it. */
    public static function urls(): ?array
    {
        if (!static::allowed()) {
            return null;
        }

        return [
            'parse' => PortalDefinition::url('quick', 'parse'),
            'add' => PortalDefinition::url('quick'),
            'today' => PortalDefinition::url('today'),
            'upcoming' => PortalDefinition::url('upcoming'),
            'inbox' => PortalDefinition::url('inbox'),
        ];
    }
}
