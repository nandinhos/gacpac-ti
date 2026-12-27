<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use App\Support\InputRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(private readonly UserService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('users.manage');

        $users = $this->service->list(InputRules::listFilters($request));

        return UserResource::collection($users);
    }

    public function store(Request $request): UserResource
    {
        $this->authorize('users.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'sector_id' => ['bail', 'nullable', 'integer', 'exists:sectors,id'],
        ]);

        return new UserResource($this->service->create($validated));
    }

    public function show(User $user): UserResource
    {
        $this->authorize('users.manage');

        return new UserResource($user->load('sector'));
    }

    public function update(Request $request, User $user): UserResource
    {
        $this->authorize('users.manage');

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['bail', 'sometimes', 'string', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'password' => ['sometimes', 'string', 'min:8'],
            'sector_id' => ['bail', 'nullable', 'integer', 'exists:sectors,id'],
        ]);

        return new UserResource($this->service->update($user, $validated));
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('users.manage');

        abort_if($user->is(request()->user()), 422, 'Você não pode desativar seu próprio usuário.');

        $this->service->deactivate($user);

        return response()->json(['message' => 'Usuário desativado com sucesso.']);
    }

    public function active(Request $request): AnonymousResourceCollection
    {
        $this->authorize('users.manage');
        InputRules::listFilters($request);

        return UserResource::collection($this->service->getActive());
    }

    public function bySector(Request $request, int $sectorId): AnonymousResourceCollection
    {
        $this->authorize('users.manage');
        InputRules::listFilters($request);

        return UserResource::collection($this->service->getBySector($sectorId));
    }
}
