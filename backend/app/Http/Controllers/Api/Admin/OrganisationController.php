<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\OrganisationCache;
use Illuminate\Http\JsonResponse;

/**
 * The organisation tree in one call - directorates (with people counts and
 * superadmins), their job roles, and each job role's subjects, with question
 * counts only - for the IT admin Directorates / Job roles pages. Served from
 * OrganisationCache, which is rebuilt on every change. Changes go through the
 * existing /directorates, /directorates/{id}/roles and /subjects endpoints.
 */
class OrganisationController extends Controller
{
    public function index(OrganisationCache $organisation): JsonResponse
    {
        return $this->success($organisation->get());
    }
}
