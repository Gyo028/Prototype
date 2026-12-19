<?php

namespace App\Services;

use App\Enums\Role;
use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Notifications\InAppNotice;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * In-app notifications: the list on each role's Notifications page and the unread count
 * beside it in the sidebar.
 *
 * Every email the app sends to a person with an account also leaves an in-app notification
 * with the same wording (see ProjectNotices::send and StaffNotifier). A few notices are
 * in-app only: hand-offs between staff that have no email (the Owner's design decisions,
 * a new customer review) and the Technical Admin's notice that an email could not be sent.
 *
 * Recording a notification never throws: the action that caused it is already saved.
 */
class InAppNotifications
{
    public const PAGE_SIZE = 15;

    public const FILTERS = ['all', 'unread', 'archived'];

    public const BODY_MAX = 200;

    /* ---------------- Recording ---------------- */

    /**
     * @param  User|iterable<User|null>|null  $users
     */
    public function notify(User|iterable|null $users, string $title, ?string $body, ?string $url, ?string $kind = null): void
    {
        $users = $users instanceof User ? [$users] : ($users ?? []);
        $notice = new InAppNotice(
            title: Str::limit(trim($title), 150),
            body: $body !== null && trim($body) !== '' ? Str::ucfirst(Str::limit(trim(strip_tags($body)), self::BODY_MAX)) : null,
            url: $this->path($url),
            kind: $kind ?? $this->kindOf($title),
        );

        foreach ($users as $user) {
            if (! $user instanceof User || ! $user->isActive()) {
                continue;
            }

            try {
                $user->notify($notice);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Records the in-app copy of an email: its heading as the title, its first line as the
     * text, and its button as the link ($fallbackUrl when the email has none).
     */
    public function fromMail(?User $user, Mailable $mail, ?string $fallbackUrl = null): void
    {
        if ($user === null) {
            return;
        }

        try {
            [$title, $body, $url] = $this->summaryOf($mail);
            $this->notify($user, $title, $body, $url ?? $fallbackUrl);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The account an email address belongs to: a login email, or an employee's own email. */
    public function userForEmail(?string $email): ?User
    {
        $email = trim((string) $email);
        if ($email === '') {
            return null;
        }

        return User::query()->where('email', $email)->first()
            ?? Employee::query()->where('email', $email)->whereNotNull('user_id')->first()?->user;
    }

    /* ---------------- Hand-offs without an email (in-app only) ---------------- */

    /** The Owner approved a design proposal: the Project Manager and the Design Specialist. */
    public function proposalApprovedByOwner(Project $project, int $version): void
    {
        $project->loadMissing('projectManager.user', 'designSpecialist.user', 'serviceRequest.customer', 'serviceRequest.eventType');
        $title = CustomerProjectController::titleOf($project->serviceRequest);
        $body = "Version {$version} of the design for {$title} was approved by the Owner and is now with the customer.";

        $this->notify($this->projectManagerOf($project), 'The Owner approved the design proposal', $body, "/project-manager/projects/{$project->project_id}", 'design');
        $this->notify($project->designSpecialist?->user, 'The Owner approved your design proposal', $body, "/design-specialist/projects/{$project->project_id}", 'design');
    }

    /** The Owner returned a design proposal for revision: the Project Manager. */
    public function proposalReturnedByOwner(Project $project, string $remarks): void
    {
        $project->loadMissing('projectManager.user', 'serviceRequest.customer', 'serviceRequest.eventType');
        $title = CustomerProjectController::titleOf($project->serviceRequest);

        $this->notify(
            $this->projectManagerOf($project),
            'The Owner returned the design proposal',
            "{$title}: {$remarks}",
            "/project-manager/projects/{$project->project_id}",
            'design',
        );
    }

    /** A customer rated a completed project: the Project Manager, who can feature it. */
    public function reviewSubmitted(Project $project, int $rating, bool $withText): void
    {
        $project->loadMissing('projectManager.user', 'serviceRequest.customer', 'serviceRequest.eventType');
        $title = CustomerProjectController::titleOf($project->serviceRequest);
        $stars = $rating.' '.($rating === 1 ? 'star' : 'stars');

        $this->notify(
            $this->projectManagerOf($project),
            'A customer left a review',
            $withText ? "{$title} was rated {$stars}. The review can be featured on the website." : "{$title} was rated {$stars}, without a written review.",
            '/project-manager/reviews',
            'review',
        );
    }

    /**
     * The project's Project Manager, or every active Project Manager when the project has
     * none with an account.
     *
     * @return User|Collection<int, User>
     */
    private function projectManagerOf(Project $project): User|Collection
    {
        return $project->projectManager?->user ?? $this->usersWithRole(Role::ProjectManager);
    }

    /** Tells the Technical Admins that an email could not be sent (in-app only). */
    public function emailFailed(string $subject, ?string $to): void
    {
        $what = $subject !== '' ? "\u{201C}{$subject}\u{201D}" : 'An email';

        $this->notify(
            $this->usersWithRole(Role::TechnicalAdmin),
            'An email could not be sent',
            $to ? "{$what} to {$to} failed. Check the mail settings and storage/logs/laravel.log." : "{$what} failed. Check the mail settings and storage/logs/laravel.log.",
            null,
            'system',
        );
    }

    /** @return Collection<int, User> active accounts with this role */
    public function usersWithRole(Role $role): Collection
    {
        return User::query()
            ->whereHas('userRole', fn ($q) => $q->where('name', $role->value))
            ->get()
            ->filter(fn (User $u) => $u->isActive())
            ->values();
    }

    /* ---------------- Reading ---------------- */

    public function unreadCount(User $user): int
    {
        return $user->notifications()->whereNull('archived_at')->whereNull('read_at')->count();
    }

    public function page(User $user, string $filter, int $page): LengthAwarePaginator
    {
        return $user->notifications()
            ->select(['id', 'data', 'read_at', 'archived_at', 'created_at'])
            ->when($filter === 'archived', fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->reorder()
            ->orderByDesc('created_at')
            ->paginate(self::PAGE_SIZE, page: $page)
            ->through(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'title' => (string) ($n->data['title'] ?? ''),
                'body' => $n->data['body'] ?? null,
                'url' => $n->data['url'] ?? null,
                'kind' => (string) ($n->data['kind'] ?? 'update'),
                'read' => $n->read_at !== null,
                'archived' => $n->archived_at !== null,
                'createdAt' => $n->created_at?->toIso8601String(),
            ]);
    }

    /** Marks it read and returns the page it opens. */
    public function open(User $user, string $id): ?string
    {
        $notification = $user->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return $notification->data['url'] ?? null;
    }

    public function markAllRead(User $user): void
    {
        $user->unreadNotifications()->whereNull('archived_at')->update(['read_at' => Carbon::now()]);
    }

    /** Hides it from the list (kept under Archived); archiving also marks it read. */
    public function archive(User $user, string $id): void
    {
        $notification = $user->notifications()->whereKey($id)->firstOrFail();
        $notification->forceFill([
            'archived_at' => Carbon::now(),
            'read_at' => $notification->read_at ?? Carbon::now(),
        ])->save();
    }

    public function archiveAllRead(User $user): void
    {
        $user->notifications()->whereNull('archived_at')->whereNotNull('read_at')->update(['archived_at' => Carbon::now()]);
    }

    /* ---------------- Helpers ---------------- */

    /**
     * Title, text and link of an email, from the fields the app's emails use.
     *
     * @return array{0: string, 1: string|null, 2: string|null}
     */
    public function summaryOf(Mailable $mail): array
    {
        $prop = fn (string $name) => property_exists($mail, $name) ? $mail->{$name} : null;

        $title = method_exists($mail, 'heading') ? (string) $mail->heading() : (string) ($prop('heading') ?? '');
        if ($title === '') {
            $title = method_exists($mail, 'envelope') ? (string) $mail->envelope()->subject : 'Update';
        }

        $lines = $prop('lines');
        $body = $prop('intro') ?? (is_array($lines) && $lines !== [] ? (string) reset($lines) : null);

        $url = $prop('buttonUrl') ?? $prop('url');

        return [$title, is_string($body) ? $body : null, is_string($url) ? $url : null];
    }

    /** "/customer/projects/12": links are stored as paths so they work on any host. */
    private function path(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $parts = parse_url($url);
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        return str_starts_with($path, '/') ? $path : '/'.$path;
    }

    /** The icon group, from the words in the title. */
    private function kindOf(string $title): string
    {
        $t = mb_strtolower($title);

        return match (true) {
            Str::contains($t, ['payment', 'bill', 'fee', 'paid', 'charge', 'dispute']) => 'payment',
            Str::contains($t, ['proposal', 'design', 'revision']) => 'design',
            Str::contains($t, ['contract']) => 'contract',
            Str::contains($t, ['consultation', 'ocular', 'visit', 'schedule', 'fabrication', 'installation', 'event', 'deadline', 'meeting']) => 'schedule',
            Str::contains($t, ['request']) => 'request',
            Str::contains($t, ['review', 'rating']) => 'review',
            Str::contains($t, ['cancel']) => 'alert',
            default => 'update',
        };
    }
}
