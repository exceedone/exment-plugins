<?php

namespace App\Plugins\ExmentHR;

use Exceedone\Exment\Enums\SystemTableName;

/**
 * The one place that reads the staff list outside Exment's scope of the data.
 *
 * The HR pack (7.3.4 and later) lets only HR see the table of the staff list; the staff see
 * colleagues through this app. So the app reads the table itself, under these rules (each one
 * is tested):
 * 1. only fixed fields: the directory fields to everyone, the personal fields only for the
 *    employee, their manager and HR. The lists are constants of Privacy and the columns are read
 *    one by one from them: nothing (no setting, no argument) widens them;
 * 2. only for a person with a role of the pack (or a system administrator): Plugin::stop()
 *    answers 403 to the others before anything is read, and every method asks again;
 * 3. the directory only for a search (a text or a department), at most LIMIT rows, in one fixed
 *    order, without pages: no request lists everyone;
 * 4. the manager is the column "manager" that an administrator adds; the staff cannot edit the
 *    staff list (the pack gives them no edit permission), so nobody makes themselves a manager;
 * 5. a page with the personal fields is written to Exment's operation log (who saw whom).
 */
class Roster
{
    /** The most employees a search of the directory shows. */
    const LIMIT = 50;

    /** The most direct reports listed for a manager. */
    const REPORTS_LIMIT = 100;

    /**
     * The directory: the employees (not retired) whose name, position or place of work has the
     * text, or who belong to the department. Directory fields only.
     *
     * @param array{q: string, department: int|null} $search from Privacy::search()
     * @return array<int, array<string, mixed>>
     */
    public static function search(array $search): array
    {
        $table = HR::table(HR::T_EMPLOYEE);
        if (!isset($table) || !HR::hasPackRole()) {
            return [];
        }
        $query = static::query();
        if (isset($search['department'])) {
            $query->where(HR::key(HR::T_EMPLOYEE, 'department'), $search['department']);
        }
        $q = $search['q'];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $userIds = static::usersNamed($like);
            $query->where(function ($w) use ($like, $userIds) {
                $w->where(HR::key(HR::T_EMPLOYEE, 'position'), 'like', $like)->orWhere(HR::key(HR::T_EMPLOYEE, 'work_location'), 'like', $like);
                if (count($userIds) > 0) {
                    $w->orWhereIn(HR::key(HR::T_EMPLOYEE, 'user'), $userIds);
                }
            });
        }
        $query->where(function ($w) {
            $w->whereNull(HR::key(HR::T_EMPLOYEE, 'status'))->orWhere(HR::key(HR::T_EMPLOYEE, 'status'), '<>', 'retired');
        });
        $rows = [];
        foreach ($query->orderBy('id')->limit(static::LIMIT)->get() as $row) {
            $rows[] = Privacy::fields(static::row($row), 'directory');
        }

        return static::named($rows);
    }

    /**
     * One employee with the fields the person may see, or null (no such employee, or no role).
     *
     * @return array<string, mixed>|null
     */
    public static function find($id): ?array
    {
        if (!ctype_digit(strval($id)) || !HR::hasPackRole() || HR::table(HR::T_EMPLOYEE) === null) {
            return null;
        }
        $row = static::query()->whereKey(intval($id))->first();
        if (!isset($row)) {
            return null;
        }
        $data = static::row($row);
        $level = Privacy::level(HR::me(), $data, HR::isHrAdmin());

        return static::named([Privacy::fields($data, $level)])[0];
    }

    /**
     * The person's own employee row (full), or null.
     *
     * @return array<string, mixed>|null
     */
    public static function mine(): ?array
    {
        $me = HR::me();
        if ($me <= 0 || !HR::hasPackRole() || HR::table(HR::T_EMPLOYEE) === null) {
            return null;
        }
        $row = static::query()->where(HR::key(HR::T_EMPLOYEE, 'user'), $me)->orderBy('id')->first();

        return isset($row) ? static::named([Privacy::fields(static::row($row), 'full')])[0] : null;
    }

    /**
     * The person's direct reports (the column "manager"), full.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function reports(): array
    {
        $me = HR::me();
        if ($me <= 0 || !HR::hasPackRole() || !Manager::columnThere()) {
            return [];
        }
        $rows = [];
        foreach (static::query()->where(HR::key(HR::T_EMPLOYEE, 'manager'), $me)->orderBy('id')->limit(static::REPORTS_LIMIT)->get() as $row) {
            $rows[] = Privacy::fields(static::row($row), 'full');
        }

        return static::named($rows);
    }

    /** Write to Exment's operation log that the person saw the personal fields of an employee. */
    public static function logPersonalView(int $employeeId): void
    {
        $user = \Exment::user();
        if (!isset($user)) {
            return;
        }
        try {
            \Exceedone\Exment\Model\OperationLog::create([
                'user_id' => intval($user->getAuthIdentifier()),
                'path' => trim(parse_url(HR::url('employee', strval($employeeId)), PHP_URL_PATH) ?: '', '/'),
                'method' => 'GET',
                'ip' => strval(request()->ip()),
                'input' => strval(json_encode(['exment_hr' => 'personal_fields', 'employee' => $employeeId])),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('ExmentHR could not write the operation log: ' . $e->getMessage());
        }
    }

    /**
     * The table of the staff list without Exment's scope of the data (see the rules above).
     *
     * @return \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>
     */
    protected static function query()
    {
        $table = HR::table(HR::T_EMPLOYEE);

        return $table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at');
    }

    /**
     * The fixed fields of a row (Privacy then keeps those of the level).
     *
     * @param mixed $row
     * @return array<string, mixed>
     */
    protected static function row($row): array
    {
        $v = EncryptedText::of($row);
        $out = ['id' => intval($row->id), 'user' => intval($v['user'] ?? 0), 'manager' => intval($v['manager'] ?? 0)];
        foreach (array_merge(Privacy::DIRECTORY_FIELDS, Privacy::PERSONAL_FIELDS) as $field) {
            if (in_array($field, ['name', 'department_name', 'manager_name', 'manager'], true)) {
                continue;
            }
            $out[$field] = $v[$field] ?? null;
        }

        return $out;
    }

    /**
     * The names: of the employee (their user), their department and their manager.
     *
     * @param array<int, array<string, mixed>> $rows from Privacy::fields(), with the raw ids kept aside
     * @return array<int, array<string, mixed>>
     */
    protected static function named(array $rows): array
    {
        if (count($rows) === 0) {
            return $rows;
        }
        $ids = array_column($rows, 'id');
        $raw = [];
        foreach (static::query()->whereIn('id', $ids)->get() as $row) {
            $v = EncryptedText::of($row);
            $raw[intval($row->id)] = ['user' => intval($v['user'] ?? 0), 'department' => intval($v['department'] ?? 0), 'manager' => intval($v['manager'] ?? 0)];
        }
        $users = static::names(SystemTableName::USER, array_merge(array_column($raw, 'user'), array_column($raw, 'manager')), 'user_name');
        $orgs = static::names(SystemTableName::ORGANIZATION, array_column($raw, 'department'), 'organization_name');
        foreach ($rows as $i => $row) {
            $r = $raw[intval($row['id'])] ?? ['user' => 0, 'department' => 0, 'manager' => 0];
            $rows[$i]['name'] = $users[$r['user']] ?? '';
            if (array_key_exists('department', $row)) {
                $rows[$i]['department_name'] = $orgs[$r['department']] ?? '';
            }
            if (($row['level'] ?? '') === 'full') {
                $rows[$i]['manager_name'] = $users[$r['manager']] ?? '';
            }
        }

        return $rows;
    }

    /**
     * Names of users or organizations (their names are shown to every user in Exment).
     *
     * @param array<int, int> $ids
     * @return array<int, string>
     */
    protected static function names(string $table, array $ids, string $column): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $model = HR::table($table);
        if (!isset($model) || count($ids) === 0) {
            return [];
        }
        $out = [];
        foreach ($model->getValueModel()->query()->withoutGlobalScopes()->whereIn('id', $ids)->get() as $row) {
            $out[intval($row->id)] = strval(array_get(EncryptedText::of($row), $column, ''));
        }

        return $out;
    }

    /**
     * The users whose name has the text.
     *
     * @return array<int, int>
     */
    protected static function usersNamed(string $like): array
    {
        $model = HR::table(SystemTableName::USER);
        if (!isset($model)) {
            return [];
        }

        return array_map('intval', $model->getValueModel()->query()->withoutGlobalScopes()->where(HR::key(SystemTableName::USER, 'user_name'), 'like', $like)->limit(200)->pluck('id')->all());
    }
}
