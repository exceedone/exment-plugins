<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Enums\ErrorCode;
use Exceedone\Exment\Enums\PluginEventTrigger;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\WorkflowAction;
use Exceedone\Exment\Model\WorkflowValue;
use Exceedone\Exment\Services\Plugin\PluginEventBase;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/**
 * The rules of the plugin on the other ways to the same data: the standard screens of Exment, the
 * list, the API, LINE, an import.
 *
 * - a step of the workflow (workflow_action_executing): a claim with something missing cannot be
 *   applied, 社労士・税理士 cannot be picked as the approver, and nobody approves a
 *   claim of their own. What was looked at then is what the step is written for: nothing another tab
 *   saves in between (listen).
 * - the saving of a line: no line is added to a claim that is applied or approved. The same for a
 *   line that comes back from the trash (listen), and for the lines that are there when they are written.
 * - a claim that comes back from the trash: without the lines that had been taken out of it (listen).
 * - a line changed on one of those ways: 合計 of its claim is worked out again at the end of the request (listen).
 * - the deleting of a file: by the page of its own record (listen).
 *
 * Each of them asks for the tables it works on, and not for the whole setup (Pack::guards).
 */
class PluginEvent extends PluginEventBase
{
    /** The field that names the column whose file is deleted (Field::FILE_DELETE_FLAG of the admin package, whose name depends on the version). */
    protected const FILE = '_file_del_';

    /** Called from the constructor of the page: what no event of the plugins tells. */
    public static function listen(): void
    {
        // read now, not at the end of the request: the request that deletes the plugin has no files left by then
        class_exists(Claims::class);

        // out of the trash: it is not saved
        Event::listen('eloquent.restoring: *', function (string $event, array $data): void {
            if (!(($data[0] ?? null) instanceof CustomValue)) {
                return;
            }
            if (Pack::guards(Claims::CLAIM, Claims::DETAIL)) {
                Claims::checkNewLine($data[0], true);
                Claims::beforeRestore($data[0]);
            }
            if (Pack::guards(Items::TABLE)) {
                Items::checkRestored($data[0]);
            }
        });
        Event::listen('eloquent.restored: *', function (string $event, array $data): void {
            if (($data[0] ?? null) instanceof CustomValue && Pack::guards(Claims::CLAIM, Claims::DETAIL)) {
                Claims::afterRestore($data[0]);
                Claims::touch($data[0]);
            }
        });
        Event::listen('eloquent.deleting: *', function (string $event, array $data): ?bool {
            $row = $data[0] ?? null;
            if (!($row instanceof CustomValue) || $row->custom_table->table_name !== Claims::DETAIL || !Pack::guards(Claims::CLAIM)) {
                return null;
            }
            // a claim goes to the trash with all its lines, and Exment deletes the ones that are there already once more: when they went
            // there is what Claims::beforeRestore() needs
            if ($row->trashed() && !$row->isForceDeleting()) {
                return false;
            }
            // a line deleted by itself, or taken out on the page of its claim. For the lines of a claim that is deleted Exment has asked
            // about the claim
            $route = request()->route();
            $table = optional(CustomTable::getEloquent(optional($route)->parameter('tableKey')))->table_name;
            if ($table === Claims::DETAIL || ($table === Claims::CLAIM && str_ends_with($route->getActionName(), 'CustomValueController@update'))) {
                Claims::checkLine($row);
            }
            return null;
        });
        Event::listen('eloquent.deleted: *', function (string $event, array $data): void {
            if (($data[0] ?? null) instanceof CustomValue && Pack::guards(Claims::CLAIM, Claims::DETAIL)) {
                Claims::afterDelete($data[0]);
                $data[0]->custom_table->table_name === Claims::DETAIL && Claims::touch($data[0]);
            }
        });
        // before a line that moves to another claim is written: which one it came from. Exment forgets it while it writes
        Event::listen('eloquent.updating: *', function (string $event, array $data): void {
            if (($data[0] ?? null) instanceof CustomValue && $data[0]->custom_table->table_name === Claims::DETAIL
                && $data[0]->isDirty(['parent_id', 'parent_type']) && Pack::guards(Claims::CLAIM)) {
                Claims::touch($data[0]);
            }
        });
        Event::listen('eloquent.saved: *', function (string $event, array $data): void {
            if (($data[0] ?? null) instanceof CustomValue && $data[0]->custom_table->table_name === Claims::DETAIL && Pack::guards(Claims::CLAIM)) {
                Claims::touch($data[0]);
            }
        });
        // the end of the request, before its answer is sent; of a job; of a command
        Event::listen(RequestHandled::class, fn () => Claims::recount());
        Event::listen(JobProcessed::class, fn () => Claims::recount());
        app()->terminating(fn () => Claims::recount());
        // a file deleted on the page of a record: before Exment begins to
        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            if (str_ends_with($event->route->getActionName(), 'CustomValueController@filedelete') && Pack::guards()
                && !Claims::mayDeleteFile($event->route->parameter('tableKey'), $event->route->parameter('id'), $event->request->input('key'), $event->request->input(static::FILE))) {
                throw new HttpResponseException(abortJson(403, ErrorCode::PERMISSION_DENY()));
            }
        });
        // Exment writes a step, in the transaction it does so in: given up when the claim is another one by now
        Event::listen('eloquent.creating: ' . WorkflowValue::class, function (WorkflowValue $value): void {
            if ($value->morph_type === Claims::CLAIM && Pack::guards(Claims::CLAIM, Claims::DETAIL)) {
                static::check(fn () => Claims::checkState(intval($value->morph_id)));
            }
        });
    }

    public function execute()
    {
        if (!($this->custom_value instanceof CustomValue) || !Pack::guards(Claims::CLAIM)) {
            return;
        }
        if (isMatchString($this->pluginOptions->event_type, PluginEventTrigger::SAVING)) {
            if (Pack::guards(Claims::DETAIL)) {
                Claims::checkNewLine($this->custom_value);
            }
            return;
        }
        if ($this->custom_value->custom_table->table_name !== Claims::CLAIM) {
            return;
        }
        $lines = Pack::guards(Claims::DETAIL);
        if ($lines) {
            static::check(fn () => Claims::expect($this->custom_value));
        }
        if ($this->workflow_action instanceof WorkflowAction) {
            static::check(fn () => Claims::checkApproval($this->custom_value, $this->workflow_action));
            static::check(fn () => Claims::checkApprovers($this->custom_value, $this->workflow_action, $this->picked()));
        }
        // turned off, a claim is applied as in Exment itself: what is missing could not be filled in on the screens of the plugin
        if ($lines && Feature::on()) {
            $action = $this->workflow_action instanceof WorkflowAction ? $this->workflow_action : null;
            static::check(fn () => Claims::checkStep($this->custom_value, $action), Pack::trans('error.fix_in_pack'));
        }
    }

    protected static function check(\Closure $rule, string $hint = ''): void
    {
        try {
            $rule();
        } catch (ValidationException $e) {
            // the screens of the plugin and the API take the error as it is
            if (Claims::isRunning() || \Exment::isApiEndpoint()) {
                throw $e;
            }
            $hint = Pack::lacking() ?: $hint;
            // the dialog of the workflow shows "toastr" as HTML
            $message = e(collect($e->errors())->flatten()->first() . $hint);
            throw new HttpResponseException(getAjaxResponse(['result' => false, 'toastr' => $message, 'message' => $message]));
        }
    }

    /**
     * Exment does not hand the next workers to the event: as the page and the list send them, or the API ("3,4"),
     * in the address or in the body.
     *
     * @return array<int, string>
     */
    protected function picked(): array
    {
        $given = fn (string $name) => collect([request()->input($name), request()->get($name)])->flatMap(fn ($value) => toArray($value))->filter(fn ($value) => is_scalar($value));
        $keys = $given('next_work_users')->map(fn ($key) => strval($key));
        foreach (['next_users' => 'user', 'next_organizations' => 'organization'] as $name => $type) {
            $keys = $keys->merge($given($name)->flatMap(fn ($ids) => explode(',', strval($ids)))->map(fn ($id) => $type . '_' . trim($id)));
        }
        return $keys->map(fn ($key) => preg_match('/^(user|organization)_(\d+)$/', $key, $m) ? $m[1] . '_' . intval($m[2]) : null)->filter()->values()->all();
    }
}
