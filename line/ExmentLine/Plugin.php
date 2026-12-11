<?php

namespace App\Plugins\ExmentLine;

/**
 * The page of this plugin under the class name of a single-type plugin.
 *
 * config.json declares several types, so Exment normally loads PluginPage, PluginBatch,
 * PluginDashboard and PluginEvent and never asks for a class called Plugin. On a site whose
 * plugins.plugin_types row lists one type only (files replaced without uploading the zip), Exment
 * builds a class called Plugin for the page on every request. This class is that page.
 *
 * The file is also the Plugin.php that the Plugin Market's upload check requires in the zip.
 */
class Plugin extends PluginPage
{
}
