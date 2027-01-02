<?php

namespace App\Services\Audit;

use App\Models\Alert;
use App\Models\AuditEvent;
use App\Models\Server;
use App\Models\ServerToken;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Presentation helpers shared by the Activity feed and the full Audit log.
 */
class AuditEventPresenter
{
    public function targetLabel(AuditEvent $event, array $names = []): string
    {
        $type = class_basename((string) $event->target_type);

        $label = match ($type) {
            'Server' => 'Server',
            'User' => 'User',
            'ServerToken' => 'Token',
            'Alert' => 'Alert',
            default => $type === '' ? '' : Str::headline($type),
        };

        $suffix = $names[$event->id] ?? $event->target_id;

        return trim($label.($suffix ? ' · '.$suffix : ''));
    }

    /**
     * @param  Collection<int, AuditEvent>  $events
     * @return array<int, string>
     */
    public function targetNames(Collection $events): array
    {
        $byType = $events
            ->filter(fn (AuditEvent $event): bool => $event->target_id !== null)
            ->groupBy(fn (AuditEvent $event): string => class_basename((string) $event->target_type));

        $ids = fn (string $type): array => $byType->get($type, collect())
            ->pluck('target_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $servers = $ids('Server') === [] ? [] : Server::withTrashed()->whereIn('id', $ids('Server'))->pluck('name', 'id')->all();
        $users = $ids('User') === [] ? [] : User::whereIn('id', $ids('User'))->pluck('name', 'id')->all();
        $tokens = $ids('ServerToken') === [] ? [] : ServerToken::whereIn('id', $ids('ServerToken'))->pluck('token_prefix', 'id')->all();
        $alerts = $ids('Alert') === [] ? [] : Alert::whereIn('id', $ids('Alert'))->pluck('title', 'id')->all();

        return $events->mapWithKeys(function (AuditEvent $event) use ($servers, $users, $tokens, $alerts): array {
            $id = (string) $event->target_id;

            $name = match (class_basename((string) $event->target_type)) {
                'Server' => $servers[$id] ?? null,
                'User' => $users[$id] ?? null,
                'ServerToken' => $tokens[$id] ?? null,
                'Alert' => $alerts[$id] ?? null,
                default => null,
            };

            return $name === null ? [] : [$event->id => $name];
        })->all();
    }

    public function metadataSummary(AuditEvent $event): string
    {
        $meta = is_array($event->meta_json) ? $event->meta_json : [];

        if ($meta === []) {
            return '—';
        }

        $parts = [];

        foreach ($meta as $key => $value) {
            $key = (string) $key;

            $normalized = strtolower($key);
            $sensitive = $normalized !== 'is_secret' && (
                str_contains($normalized, 'password')
                || str_contains($normalized, 'secret')
                || str_contains($normalized, 'token_cipher')
                || $normalized === 'token'
                || str_ends_with($normalized, '_token')
                || str_ends_with($normalized, '.token')
                || $normalized === 'authorization'
            );

            if ($sensitive) {
                $parts[] = $key.'=[redacted]';

                continue;
            }

            $rendered = match (true) {
                is_array($value), is_object($value) => '[structured]',
                is_bool($value) => $value ? 'true' : 'false',
                $value === null => '—',
                default => Str::limit((string) $value, 48),
            };

            $parts[] = $key.'='.$rendered;
        }

        return implode(' · ', $parts);
    }
}
