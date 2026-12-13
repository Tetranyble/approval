<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources;

/**
 * Strict public projection: audit payloads, internal request IDs, database PKs,
 * revision tokens and host user IDs never cross the HTTP boundary by default.
 */
class ApprovalPublicFields
{
    private const SUMMARY = [
        'uuid', 'workflow_key', 'subject_type',
        'status', 'last_changed_at',
    ];

    public static function item(array $value): array
    {
        if (array_key_exists('event_type', $value)) {
            return self::only($value, ['uuid', 'sequence', 'event_type', 'occurred_at']);
        }
        if (array_key_exists('handler_key', $value)) {
            return self::only($value, [
                'uuid', 'approval_uuid', 'workflow_key', 'stage_key', 'handler_key',
                'rule_key', 'rule_version', 'automation_reason', 'requested_at', 'expiry_at',
            ]);
        }
        if (array_key_exists('principal_id', $value) && array_key_exists('weight', $value)) {
            return self::only($value, [
                'uuid', 'approval_uuid', 'workflow_key', 'subject_type',
                'stage_key', 'weight', 'ordinal', 'business_ordered', 'activated_at', 'expiry_at',
            ]);
        }

        return self::only($value, self::SUMMARY);
    }

    public static function detail(array $value): array
    {
        $result = self::only($value, [...self::SUMMARY, 'predecessor_uuid']);
        $result['stages'] = array_map(static fn (array $stage): array => self::only(
            $stage, ['uuid', 'stage_key', 'status', 'activated_at', 'expiry_at']
        ), $value['stages'] ?? []);
        $result['decisions'] = array_map(static fn (array $decision): array => self::only(
            $decision, ['uuid', 'stage_key', 'vote', 'decided_at', 'recorded_at', 'delegated', 'reason_code', 'automatic', 'retained']
        ), $value['decisions'] ?? []);
        $result['exception_reviews'] = array_map(static fn (array $review): array => self::only(
            $review, ['uuid', 'stage_key', 'rule_key', 'rule_version', 'status', 'reviewed_at', 'reason_code']
        ), $value['exception_reviews'] ?? []);

        return $result;
    }

    private static function only(array $input, array $allowed): array
    {
        return array_intersect_key($input, array_flip($allowed));
    }
}
