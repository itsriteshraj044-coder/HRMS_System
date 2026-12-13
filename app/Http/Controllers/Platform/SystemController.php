<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\System\BackupService;
use App\Services\System\SystemHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Super Admin → System: deployment health checks and backups. */
class SystemController extends Controller
{
    public function __construct(private readonly BackupService $backups, private readonly AuditLogger $audit) {}

    public function index(SystemHealth $health): View
    {
        return view('platform.system.index', [
            'checks' => $health->checks(),
            'backups' => Gate::allows('system.backups') ? $this->backups->list() : [],
            'canBackup' => Gate::allows('system.backups'),
            'retention' => (int) config('hrms.backups.retention_days'),
        ]);
    }

    public function backup(): RedirectResponse
    {
        @set_time_limit(600);
        $db = $this->backups->backupDatabase();
        $files = config('hrms.backups.include_files') ? $this->backups->backupFiles() : null;
        $this->audit->log('system.backup_created', null, new: ['database' => $db, 'files' => $files]);

        return back()->with('status', __('system.backup_done'));
    }

    public function download(string $name): BinaryFileResponse
    {
        $path = $this->backups->path($name);
        $this->audit->log('system.backup_downloaded', null, new: ['file' => $name]);

        $response = response()->download($path, $name, ['X-Content-Type-Options' => 'nosniff']);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function destroy(string $name): RedirectResponse
    {
        $this->backups->delete($name);
        $this->audit->log('system.backup_deleted', null, old: ['file' => $name]);

        return back()->with('status', __('system.backup_deleted'));
    }
}
