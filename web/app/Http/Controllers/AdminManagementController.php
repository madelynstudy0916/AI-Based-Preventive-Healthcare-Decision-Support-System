<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\NewPasswordRequirements;
use App\Rules\UniqueNormalizedEmail;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class AdminManagementController extends Controller
{
    public function index(Request $request)
    {
        $searchInput = $request->query('search');
        if (is_string($searchInput)) {
            $request->merge(['search' => trim($searchInput)]);
        }

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(['all', 'active', 'inactive'])],
        ]);
        $search = $validated['search'] ?? '';
        $status = $validated['status'] ?? 'all';

        $admins = User::query()
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN])
            ->when($search !== '', function ($query) use ($search): void {
                $pattern = '%'.mb_strtolower($search).'%';

                $query->where(function ($query) use ($pattern): void {
                    $query->whereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
                });
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderByRaw("CASE WHEN role = 'super_admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'is_active', 'created_at']);

        $aggregate = User::query()
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN])
            ->selectRaw(
                'COUNT(*) AS total_admins, COUNT(CASE WHEN is_active = ? THEN 1 END) AS active_admins, COUNT(CASE WHEN is_active = ? THEN 1 END) AS inactive_admins, COUNT(CASE WHEN role = ? THEN 1 END) AS normal_admins',
                [true, false, User::ROLE_ADMIN],
            )
            ->first();

        $statistics = [
            'total' => (int) $aggregate->total_admins,
            'active' => (int) $aggregate->active_admins,
            'inactive' => (int) $aggregate->inactive_admins,
        ];
        $hasNormalAdmins = (int) $aggregate->normal_admins > 0;

        return view('admin.admins.index', compact('admins', 'hasNormalAdmins', 'statistics', 'search', 'status'));
    }

    public function create()
    {
        return view('admin.admins.create');
    }

    public function store(Request $request)
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', new UniqueNormalizedEmail],
            'password' => ['required', 'string', 'confirmed', new NewPasswordRequirements],
        ], ['password.confirmed' => 'Your password confirmation does not match.']);

        try {
            $admin = new User;
            $admin->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
            ])->save();
        } catch (UniqueConstraintViolationException $exception) {
            $emailExists = User::query()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$validated['email']])
                ->exists();

            if (! $emailExists) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'email' => UniqueNormalizedEmail::MESSAGE,
            ]);
        }

        RateLimiter::hit('email-verification:'.$admin->getAuthIdentifier(), 60);

        try {
            $admin->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            Log::warning('Admin verification email delivery failed.', [
                'admin_id' => $admin->getKey(),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return redirect()->route('admin.admins.index')->with(
                'error',
                "We couldn't send the verification email right now. Please try again."
            );
        }

        return redirect()->route('admin.admins.index')->with(
            'status',
            'Admin created successfully. A verification email has been sent.'
        );
    }

    public function edit(User $admin)
    {
        abort_unless($admin->role === User::ROLE_ADMIN, 404);

        return view('admin.admins.edit', compact('admin'));
    }

    public function update(Request $request, User $admin)
    {
        abort_unless($admin->role === User::ROLE_ADMIN, 404);

        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'bail', 'required', 'string', 'email', 'max:255',
                new UniqueNormalizedEmail($admin->id),
            ],
        ]);

        $emailChanged = Str::lower(trim($admin->email)) !== $validated['email'];
        $admin->forceFill([
            ...$validated,
            ...($emailChanged ? ['email_verified_at' => null] : []),
        ])->save();

        if ($emailChanged) {
            RateLimiter::hit('email-verification:'.$admin->getAuthIdentifier(), 60);

            try {
                $admin->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                Log::warning('Admin email-change verification delivery failed.', [
                    'admin_id' => $admin->getKey(),
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                ]);

                return redirect()->route('admin.admins.index')->with(
                    'error',
                    'Admin details were updated, but the verification email could not be sent. The Admin can request another verification email after signing in.'
                );
            }

            return redirect()->route('admin.admins.index')->with(
                'status',
                'Admin details were updated. A verification email was sent to the new address.'
            );
        }

        return redirect()->route('admin.admins.index')->with('status', 'Admin updated successfully.');
    }

    public function deactivate(Request $request, User $admin)
    {
        abort_if($request->user()->is($admin), 403);
        abort_unless($admin->role === User::ROLE_ADMIN, 404);

        $admin->forceFill(['is_active' => false])->save();

        return redirect()->route('admin.admins.index')->with('status', 'Admin deactivated successfully.');
    }

    public function reactivate(User $admin)
    {
        abort_unless($admin->role === User::ROLE_ADMIN, 404);

        $admin->forceFill(['is_active' => true])->save();

        return redirect()->route('admin.admins.index')->with('status', 'Admin reactivated successfully.');
    }

    public function destroy(Request $request, User $admin)
    {
        abort_if($request->user()->is($admin), 403);
        abort_unless($admin->role === User::ROLE_ADMIN, 404);

        try {
            $deleted = DB::transaction(function () use ($admin): bool {
                $target = User::query()->lockForUpdate()->findOrFail($admin->id);

                abort_unless($target->role === User::ROLE_ADMIN, 404);

                if ($this->hasRetainedCarePulseRecords($target)) {
                    return false;
                }

                $target->delete();

                return true;
            });
        } catch (Throwable $exception) {
            if ($exception instanceof HttpExceptionInterface || $exception instanceof ModelNotFoundException) {
                throw $exception;
            }

            Log::error('Admin account deletion failed.', [
                'admin_id' => $admin->id,
                'exception' => $exception,
            ]);

            return redirect()->route('admin.admins.index')->with(
                'error',
                'The Admin account could not be deleted. No changes were saved. Deactivate the account instead.'
            );
        }

        if (! $deleted) {
            return redirect()->route('admin.admins.index')->with(
                'error',
                'This Admin has linked CarePulse records. Deactivate the account to preserve those records.'
            );
        }

        return redirect()->route('admin.admins.index')->with('status', 'Admin deleted successfully.');
    }

    private function hasRetainedCarePulseRecords(User $admin): bool
    {
        return $admin->healthRecords()->exists()
            || $admin->healthMeasurements()->exists()
            || $admin->predictionResults()->exists()
            || $admin->recommendations()->exists()
            || $admin->inAppNotifications()->exists()
            || DB::table('assessment_email_deliveries')->where('user_id', $admin->id)->exists()
            || DB::table('health_update_reminder_deliveries')->where('user_id', $admin->id)->exists();
    }
}
