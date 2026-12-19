<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreEpicRequest;
use App\Http\Requests\Api\V1\UpdateEpicRequest;
use App\Http\Resources\V1\EpicResource;
use App\Models\Epic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;

class EpicController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Epic::query()->withCount('attachments');

        if ($request->filled('repository_url')) {
            $query->where('repository_url', $request->input('repository_url'));
        }

        return EpicResource::collection($query->get());
    }

    public function store(StoreEpicRequest $request): EpicResource
    {
        $data = $request->validated();
        $teamIds = Arr::pull($data, 'team_ids');

        $epic = Epic::create($data);

        if ($teamIds) {
            $epic->syncTeamsAs($request->user(), $teamIds);
        }

        return new EpicResource($epic);
    }

    public function show(Epic $epic): EpicResource
    {
        $epic->loadCount('attachments');

        return new EpicResource($epic);
    }

    public function update(UpdateEpicRequest $request, Epic $epic): EpicResource
    {
        $data = $request->validated();
        $teamIds = Arr::pull($data, 'team_ids');

        $epic->update($data);

        if ($teamIds) {
            $epic->syncTeamsAs($request->user(), $teamIds);
        }

        return new EpicResource($epic);
    }

    public function destroy(Epic $epic): JsonResponse
    {
        $epic->delete();

        return response()->json(null, 204);
    }
}
