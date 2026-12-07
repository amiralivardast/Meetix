<?php

namespace App\Http\Controllers\Api\V1;

use App\Filters\Api\V1\UserAccessAuditFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UserAccessAudit\IndexUserAccessAuditsRequest;
use App\Http\Resources\Api\V1\UserAccessAuditResource;
use App\Models\UserAccessAudit;

class AdminUserAccessAuditController extends Controller
{
    public function index(
        IndexUserAccessAuditsRequest $request,
        UserAccessAuditFilter $filter
    ) {
        $audits = $filter
            ->apply(UserAccessAudit::query(), $request->validated())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return UserAccessAuditResource::collection($audits);
    }

    public function show(UserAccessAudit $userAccessAudit): UserAccessAuditResource
    {
        $this->authorize('view', $userAccessAudit);

        return new UserAccessAuditResource($userAccessAudit);
    }
}
