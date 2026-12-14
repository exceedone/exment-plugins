<?php

namespace App\Plugins\ExmentPMBacklog;

/**
 * The file server workspace of an Exment project (ExmentPM's Files tab), as SharedFileImporter
 * writes into it: folders by path and files from bytes. The run has no user, so it acts as the
 * system (the file server's Access with the system's rights), as the schedule of the file server does.
 *
 * Exment's classes are named by strings: the plugin runs on an Exment without the file server.
 */
class ProjectFiles
{
    protected const LIBRARY = 'Exceedone\Exment\Services\FileServer\Library';
    protected const ACCESS = 'Exceedone\Exment\Services\FileServer\Access';
    protected const PORTAL_FILES = 'App\Plugins\ExmentPM\PortalFiles';

    /** @var object the file server's Library */
    protected $library;

    /** @var object the workspace of the project */
    protected $workspace;

    /**
     * @param object $library
     * @param object $workspace
     */
    public function __construct($library, $workspace)
    {
        $this->library = $library;
        $this->workspace = $workspace;
    }

    /**
     * The workspace of the project, when the file server is used and the project has one.
     */
    public static function forProject(int $projectId): ?self
    {
        if (!class_exists(static::LIBRARY) || !class_exists(static::ACCESS) || !class_exists(static::PORTAL_FILES)) {
            return null;
        }
        if (!boolval(call_user_func([static::LIBRARY, 'featureEnabled']))) {
            return null;
        }
        $workspace = call_user_func([static::PORTAL_FILES, 'workspaceOf'], $projectId);
        if (!$workspace) {
            return null;
        }
        $accessClass = static::ACCESS;
        $libraryClass = static::LIBRARY;

        return new self(new $libraryClass(new $accessClass(null, true)), $workspace);
    }

    /** The id of the workspace (its pages in the file server). */
    public function workspaceId(): int
    {
        return intval($this->workspace->id);
    }

    /**
     * The folder of a path ("Backlog/Docs/2026"), made when it is not there.
     *
     * @return object|null the folder (null: the top of the workspace)
     */
    public function folder(string $path)
    {
        return $this->library->ensurePath($this->workspace, null, $path);
    }

    /**
     * A file into a folder: a new file, or a new version of the file of the same name.
     *
     * @param object|null $folder
     * @return int the file's id
     */
    public function store($folder, string $name, string $bytes, string $comment): int
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pmbl');
        if ($tmp === false) {
            throw new \RuntimeException('no temporary file');
        }
        try {
            file_put_contents($tmp, $bytes);
            $node = $this->library->storeFile($this->workspace, $folder, $name, $tmp, $comment);

            return intval($node->id);
        } finally {
            @unlink($tmp);
        }
    }
}
