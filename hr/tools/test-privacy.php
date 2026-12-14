<?php
// ExmentHR: who sees what of an employee, and the tasks (Privacy). Plain PHP, no Exment needed:
//   php hr/tools/test-privacy.php
$dir = dirname(__DIR__) . '/ExmentHR';
require $dir . '/Privacy.php';

use App\Plugins\ExmentHR\Privacy;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

$emp = ['id' => 5, 'user' => 10, 'manager' => 20, 'name' => '山田', 'department' => 3, 'department_name' => '営業部', 'position' => '主任',
    'extension' => '1234', 'work_location' => '本社', 'employee_no' => 'E001', 'employment_type' => 'regular', 'join_date' => '2020-04-01',
    'status' => 'active', 'note' => '健康のこと', 'manager_name' => '佐藤'];

// levels
$check('the employee: full', Privacy::level(10, $emp, false) === 'full');
$check('the manager: full', Privacy::level(20, $emp, false) === 'full');
$check('the HR staff: full', Privacy::level(99, $emp, true) === 'full');
$check('another employee: directory', Privacy::level(30, $emp, false) === 'directory');
$check('no user (0) is never the employee or the manager', Privacy::level(0, ['user' => 0, 'manager' => 0], false) === 'directory'
    && Privacy::level(0, $emp, false) === 'directory');
$check('an employee without a manager: only self and HR', Privacy::level(20, ['user' => 10], false) === 'directory');

// fields
$d = Privacy::fields($emp, 'directory');
$check('directory: only the directory fields', array_keys($d) === ['id', 'name', 'department', 'department_name', 'position', 'extension', 'work_location', 'level'], array_keys($d));
foreach (['employee_no', 'employment_type', 'join_date', 'status', 'note', 'manager', 'manager_name', 'user'] as $f) {
    $check("directory: no $f", !array_key_exists($f, $d));
}
$f = Privacy::fields($emp, 'full');
$check('full: the personal fields too', $f['note'] === '健康のこと' && $f['join_date'] === '2020-04-01' && $f['manager_name'] === '佐藤' && $f['level'] === 'full');
$check('full: still not the raw user id', !array_key_exists('user', $f));
$check('a level not known is the directory', !array_key_exists('note', Privacy::fields($emp, 'everything')));

// the search of the directory
$check('no text and no department: nothing listed', Privacy::search('', '') === null && Privacy::search('  ', null) === null && Privacy::search('', '0') === null);
$check('a text', Privacy::search(' 山田 ', '') === ['q' => '山田', 'department' => null]);
$check('a department', Privacy::search('', '3') === ['q' => '', 'department' => 3]);
$check('a department not a number', Privacy::search('', '3 OR 1=1') === null && Privacy::search('x', '-1') === ['q' => 'x', 'department' => null]);
$check('a long text is cut, control characters refused', mb_strlen(Privacy::search(str_repeat('あ', 80), '')['q']) === 50 && Privacy::search("a\x00b", '') === null);

// progress and tasks
$check('progress', Privacy::progress([['done' => '1'], ['done' => '0'], ['done' => null], ['done' => true]]) === ['done' => 2, 'total' => 4, 'rate' => 50]);
$check('no tasks', Privacy::progress([]) === ['done' => 0, 'total' => 0, 'rate' => 0]);
$open = Privacy::openTasks([
    ['id' => 1, 'due_date' => '2026-12-20', 'done' => '0'],
    ['id' => 2, 'due_date' => '2026-12-01', 'done' => '0'],
    ['id' => 3, 'due_date' => null, 'done' => '0'],
    ['id' => 4, 'due_date' => '2026-11-01', 'done' => '1'],
    ['id' => 5, 'due_date' => '2026-12-04', 'done' => '0'],
], '2026-12-05');
$check('open tasks: late first, by due date, none last, done left out', array_column($open, 'id') === [2, 5, 1, 3] && array_column($open, 'late') === [true, true, false, false], $open);

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
