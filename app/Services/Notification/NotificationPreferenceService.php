<?php

namespace App\Services\Notification;

use App\Models\NotificationPreference;
use App\Models\User;

final class NotificationPreferenceService
{
    /**
     * Role-specific relevant categories.
     *
     * @return list<string>
     */
    public function categoriesForUser(User $user): array
    {
        if ($user->isSuperAdmin()) {
            return ['system', 'security', 'iot', 'payment', 'gate', 'maintenance', 'parking', 'reservation', 'vehicle'];
        }

        if ($user->isVendor()) {
            return ['parking', 'payment', 'reservation', 'gate', 'iot', 'vehicle', 'maintenance', 'security', 'system'];
        }

        return ['parking', 'payment', 'reservation', 'vehicle', 'security'];
    }

    /**
     * Retrieve normalized user notification preferences for all role-relevant categories.
     *
     * @return list<array<string, mixed>>
     */
    public function getForUser(User $user): array
    {
        $categories = $this->categoriesForUser($user);
        $mandatory = (array) config('notifications.mandatory_categories', ['security']);

        $existing = NotificationPreference::where('user_id', $user->id)
            ->get()
            ->keyBy(fn (NotificationPreference $p) => $p->category?->value ?? (string) $p->category);

        $rows = [];
        foreach ($categories as $cat) {
            /** @var ?NotificationPreference $pref */
            $pref = $existing->get($cat);
            $isMandatory = in_array($cat, $mandatory, true);

            $rows[] = [
                'category' => $cat,
                'in_app_enabled' => $isMandatory ? true : ($pref ? (bool) $pref->in_app_enabled : true),
                'email_enabled' => $pref ? (bool) $pref->email_enabled : false,
                'push_enabled' => $pref ? (bool) $pref->push_enabled : false,
                'mandatory' => $isMandatory,
            ];
        }

        return $rows;
    }

    /**
     * Update preferences for a user. Mandatory security in-app notifications cannot be disabled.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function updateForUser(User $user, array $items): array
    {
        $allowed = $this->categoriesForUser($user);
        $mandatory = (array) config('notifications.mandatory_categories', ['security']);

        foreach ($items as $item) {
            $category = strtolower(trim((string) ($item['category'] ?? '')));
            if ($category === '' || ! in_array($category, $allowed, true)) {
                continue;
            }

            $isMandatory = in_array($category, $mandatory, true);
            $inApp = $isMandatory ? true : (bool) ($item['in_app_enabled'] ?? true);
            $email = (bool) ($item['email_enabled'] ?? false);
            $push = (bool) ($item['push_enabled'] ?? false);

            NotificationPreference::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'category' => $category,
                ],
                [
                    'in_app_enabled' => $inApp,
                    'email_enabled' => $email,
                    'push_enabled' => $push,
                ]
            );
        }

        return $this->getForUser($user);
    }

    public function isChannelEnabled(User $user, string $category, string $channel = 'in_app'): bool
    {
        $cat = strtolower(trim($category));
        $mandatory = (array) config('notifications.mandatory_categories', ['security']);
        if ($channel === 'in_app' && in_array($cat, $mandatory, true)) {
            return true;
        }

        $pref = NotificationPreference::where('user_id', $user->id)
            ->where('category', $cat)
            ->first();

        if (! $pref) {
            return $channel === 'in_app';
        }

        return match ($channel) {
            'email' => (bool) $pref->email_enabled,
            'push' => (bool) $pref->push_enabled,
            default => (bool) $pref->in_app_enabled,
        };
    }
}
