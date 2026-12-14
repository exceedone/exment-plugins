<?php

namespace App\Plugins\ExmentPM;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The custom attributes of a project, a pane of its settings:
 *
 *   GET  {id}/attributes   the definitions (the deleted too)
 *   POST {id}/attributes   action=save | delete | restore | order
 *
 * The project's manager only, while the project uses custom attributes (its switch).
 */
trait PortalAttributesTrait
{
    public function attributes(Request $request, $id)
    {
        $project = $this->attributesProject($id);

        return response()->json(['ok' => true, 'attributes' => PortalAttributes::state(intval($project->id))]);
    }

    public function postAttributes(Request $request, $id)
    {
        $project = $this->attributesProject($id);
        $pid = intval($project->id);
        $me = intval(\Exment::getUserId());
        $action = strval($request->input('action', ''));
        try {
            [$status, $error, $message] = PortalAttributes::apply($pid, $action, (array) $request->all(), $me);
        } catch (\Throwable $e) {
            Log::error('pm_portal attributes: ' . $action . ' for project ' . $pid . ' failed (' . get_class($e) . ': ' . $e->getMessage() . ')');

            return PortalDefinition::jsonError(500, 'server_error');
        }
        if ($error !== null) {
            return PortalDefinition::jsonError($status, $error, $message !== null ? ['message' => $message] : []);
        }

        return response()->json(['ok' => true, 'attributes' => PortalAttributes::state($pid)]);
    }

    /** The project, when its manager asks and it uses custom attributes; 404 otherwise. */
    protected function attributesProject($id)
    {
        $project = $this->findProject($id);
        if (!PortalAttributes::projectOn($project) || !PortalMembership::canManage($project)) {
            abort(404);
        }

        return $project;
    }
}
