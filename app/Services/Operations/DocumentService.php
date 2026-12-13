<?php

namespace App\Services\Operations;

use App\Models\Document;
use App\Models\DocumentAcknowledgement;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\User;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Support\Files\SecureFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Company documents (employee_id null, visible to everyone with
 * documents.view) and employee documents (visible to the employee when
 * shared, and to documents.view within scope). New uploads create a new
 * version; acknowledgements are per version.
 */
class DocumentService
{
    public function __construct(private readonly RecordScope $scope, private readonly AuditLogger $audit) {}

    public function canView(Document $doc, User $user): bool
    {
        if ($doc->employee_id === null) {
            return Gate::forUser($user)->allows('documents.view');
        }
        $me = $this->scope->employeeFor($user);
        if ($me && $me->id === $doc->employee_id) {
            return $doc->visible_to_employee;
        }

        foreach (['documents.manage', 'documents.view'] as $perm) {
            if (Gate::forUser($user)->allows($perm) && $this->scope->canSeeEmployee($user, $perm, $doc->employee_id)) {
                return true;
            }
        }

        return false;
    }

    public function canManage(?int $employeeId, User $user): bool
    {
        if (! Gate::forUser($user)->allows('documents.manage')) {
            return false;
        }

        return $employeeId === null ? $this->scope->visibleEmployeeIds($user, 'documents.manage') === null : $this->scope->canSeeEmployee($user, 'documents.manage', $employeeId);
    }

    /** @param array<string,mixed> $data */
    public function upload(array $data, UploadedFile $file, User $by): Document
    {
        $stored = SecureFiles::store($file, 'documents');

        return DB::transaction(function () use ($data, $stored, $by) {
            $doc = Document::create($data + ['path' => $stored['path'], 'mime' => $stored['mime'], 'size' => $stored['size'], 'uploaded_by_user_id' => $by->id]);
            DocumentVersion::create(['document_id' => $doc->id, 'version' => 1, 'path' => $stored['path'], 'mime' => $stored['mime'], 'size' => $stored['size'], 'uploaded_by_user_id' => $by->id]);
            $this->audit->log('document.uploaded', $doc, new: ['title' => $doc->title]);

            return $doc;
        });
    }

    public function newVersion(Document $doc, UploadedFile $file, User $by): void
    {
        $stored = SecureFiles::store($file, 'documents');
        DB::transaction(function () use ($doc, $stored, $by) {
            $v = $doc->version + 1;
            DocumentVersion::create(['document_id' => $doc->id, 'version' => $v, 'path' => $stored['path'], 'mime' => $stored['mime'], 'size' => $stored['size'], 'uploaded_by_user_id' => $by->id]);
            $doc->forceFill(['version' => $v, 'path' => $stored['path'], 'mime' => $stored['mime'], 'size' => $stored['size']])->save();
            $this->audit->log('document.version', $doc, new: ['version' => $v]);
        });
    }

    public function acknowledge(Document $doc, Employee $employee): void
    {
        if (! $doc->requires_acknowledgement) {
            throw ValidationException::withMessages(['action' => __('documents.errors.no_ack')]);
        }
        DocumentAcknowledgement::query()->firstOrCreate(['document_id' => $doc->id, 'employee_id' => $employee->id, 'version' => $doc->version], ['acknowledged_at' => now()]);
    }

    public function hasAcknowledged(Document $doc, ?Employee $employee): bool
    {
        return $employee !== null && DocumentAcknowledgement::query()->where('document_id', $doc->id)->where('employee_id', $employee->id)->where('version', $doc->version)->exists();
    }

    public function delete(Document $doc): void
    {
        foreach ($doc->versions()->pluck('path') as $path) {
            SecureFiles::delete($path);
        }
        $this->audit->log('document.deleted', $doc, old: ['title' => $doc->title]);
        $doc->delete();
    }
}
