<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Plugin as PluginModel;

/**
 * The names the classes of the plugin share: its words, its views, its addresses.
 */
class Pack
{
    public const NAME = 'ExmentExpense';

    /** The words: resources/lang/<locale>/expense.php */
    public const LANG = 'exment_exment_expense::expense.';

    public const VIEWS = 'exment_exment_expense::';

    public static function plugin(): ?PluginModel
    {
        return PluginModel::getPluginByName(static::NAME);
    }

    /** A word in the language of the person. @param array<string, mixed> $replace */
    public static function trans(string $key, array $replace = []): string
    {
        $text = trans(static::LANG . $key, $replace);
        return is_string($text) ? $text : static::LANG . $key;
    }

    /**
     * The words of public/app.js: "js" as they are, and the names both sides use.
     *
     * @return array<string, string>
     */
    public static function words(): array
    {
        $group = fn (string $key) => (array)trans(static::LANG . $key);
        return \Illuminate\Support\Arr::dot($group('js') + ['field' => $group('field')]);
    }

    /** The full address of a screen of the plugin. */
    public static function url(string $path = ''): string
    {
        $plugin = static::plugin();
        return is_null($plugin) ? '' : ($path === '' ? $plugin->getFullUrl() : $plugin->getFullUrl($path));
    }

    /** Turned on, and its setup done. */
    public static function ready(): bool
    {
        return Feature::on() && Setup::ready();
    }

    /**
     * Used here, and these tables are there: what a rule of the plugin needs (PluginEvent). Not the whole setup: a column that is
     * deleted, or no 経費項目 left, closes the screens, and must not let somebody approve a claim of their own. Nor must turning the
     * feature off: the screens are closed then, and the claims are still there. Whoever wants Exment as it is without these rules
     * turns the plugin itself off. A site where the setup never ran and the feature is off has none of them: 経費項目 is made by it.
     */
    public static function guards(string ...$tables): bool
    {
        return (Feature::on() || !is_null(CustomTable::getEloquent(Items::TABLE))) && collect($tables)->every(fn ($table) => !is_null(CustomTable::getEloquent($table)));
    }

    /** What is added to the message of a rule on a standard screen: who only uses those does not see that the setup is incomplete. */
    public static function lacking(): string
    {
        return Feature::on() && !Setup::ready() ? static::trans('error.setup_missing') : '';
    }

    /** More time for this request, where the server lets PHP set it: a page has 30 seconds, and on Windows the waiting counts too. */
    public static function allow(int $seconds): void
    {
        $now = intval(ini_get('max_execution_time'));
        if ($now > 0 && $now < $seconds && function_exists('set_time_limit')) {
            @set_time_limit($seconds);
        }
    }

    public static function isAdmin(): bool
    {
        $user = \Exment::user();
        return !is_null($user) && $user->hasPermission(Permission::SYSTEM);
    }
}
