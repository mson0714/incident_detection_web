<?php

namespace App\Http\Controllers;

use App\Support\CameraAssignments;
use Illuminate\Http\JsonResponse;

/** Public list of the cameras each model watches (catalog rows plus the siting reason). */
class MonitoringCameraController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => CameraAssignments::all()]);
    }
}
