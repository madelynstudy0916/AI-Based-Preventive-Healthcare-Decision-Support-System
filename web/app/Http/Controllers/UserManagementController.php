<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class UserManagementController extends Controller
{
    private const PAGE_SIZE = 15;

    private const USER_FIELDS = ['id', 'name', 'email', 'email_verified_at', 'is_active', 'created_at'];

    public function index(Request $request): Response
    {
        $allowedParameters = ['search', 'status', 'verification', 'page'];
        $queryParameters = $request->query();

        if (is_string($queryParameters['search'] ?? null)) {
            $queryParameters['search'] = trim($queryParameters['search']);
        }

        $validator = Validator::make($queryParameters, [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(['all', 'active', 'inactive'])],
            'verification' => ['sometimes', 'string', Rule::in(['all', 'verified', 'unverified'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $validator->after(function ($validator) use ($queryParameters, $allowedParameters): void {
            foreach (array_diff(array_keys($queryParameters), $allowedParameters) as $parameter) {
                $validator->errors()->add($parameter, 'This query parameter is not supported.');
            }
        });

        $filters = $validator->validate();
        $search = $filters['search'] ?? '';
        $status = $filters['status'] ?? 'all';
        $verification = $filters['verification'] ?? 'all';

        $usersQuery = User::query()
            ->where('role', User::ROLE_USER)
            ->select(self::USER_FIELDS)
            ->when($search !== '', function ($query) use ($search): void {
                $pattern = '%'.mb_strtolower($search).'%';

                $query->where(function ($query) use ($pattern): void {
                    $query->whereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
                });
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($verification === 'verified', fn ($query) => $query->whereNotNull('email_verified_at'))
            ->when($verification === 'unverified', fn ($query) => $query->whereNull('email_verified_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $users = $usersQuery
            ->paginate(self::PAGE_SIZE, self::USER_FIELDS, 'page', $filters['page'] ?? null)
            ->withQueryString();

        $statistics = User::query()
            ->where('role', User::ROLE_USER)
            ->selectRaw(
                'COUNT(*) AS total_users, COUNT(CASE WHEN is_active = ? THEN 1 END) AS active_users, COUNT(CASE WHEN is_active = ? THEN 1 END) AS inactive_users',
                [true, false],
            )
            ->first();

        $response = response()->view('admin.users.index', [
            'users' => $users,
            'search' => $search,
            'status' => $status,
            'verification' => $verification,
            'statistics' => [
                'total' => (int) $statistics->total_users,
                'active' => (int) $statistics->active_users,
                'inactive' => (int) $statistics->inactive_users,
            ],
        ]);

        return $response->header('Cache-Control', 'private, no-store');
    }

    public function show(int $user): Response|View
    {
        $account = User::query()
            ->whereKey($user)
            ->where('role', User::ROLE_USER)
            ->firstOrFail(self::USER_FIELDS);

        $response = response()->view('admin.users.show', ['account' => $account]);

        return $response->header('Cache-Control', 'private, no-store');
    }

    public function deactivate(Request $request, int $user): RedirectResponse
    {
        $this->ensureActiveSuperAdmin($request);

        $account = $this->findRegularUserForStatusChange($user);

        if (! $account->is_active) {
            return redirect()->route('admin.users.show', $account->id)
                ->with('status', 'This user account is already inactive.');
        }

        $account->is_active = false;
        User::query()->whereKey($account->id)->where('is_active', true)
            ->update(['is_active' => $account->is_active]);

        return redirect()->route('admin.users.show', $account->id)
            ->with('status', 'User account deactivated successfully.');
    }

    public function reactivate(Request $request, int $user): RedirectResponse
    {
        $this->ensureActiveSuperAdmin($request);

        $account = $this->findRegularUserForStatusChange($user);

        if ($account->is_active) {
            return redirect()->route('admin.users.show', $account->id)
                ->with('status', 'This user account is already active.');
        }

        $account->is_active = true;
        User::query()->whereKey($account->id)->where('is_active', false)
            ->update(['is_active' => $account->is_active]);

        return redirect()->route('admin.users.show', $account->id)
            ->with('status', 'User account reactivated successfully.');
    }

    private function ensureActiveSuperAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->isSuperAdmin() && $request->user()->is_active,
            403,
        );
    }

    private function findRegularUserForStatusChange(int $id): User
    {
        return User::query()
            ->whereKey($id)
            ->where('role', User::ROLE_USER)
            ->firstOrFail(['id', 'role', 'is_active']);
    }
}
