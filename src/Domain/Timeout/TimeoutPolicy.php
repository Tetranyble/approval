<?php

namespace Tetranyble\Approval\Domain\Timeout;

class TimeoutPolicy
{
    /** @param list<TimeoutSchedule> $actions */
    private function __construct(
        private array $actions
    ) {}

    public static function disabled(): self
    {
        return new self([]);
    }

    /**
     * @param  non-empty-list<TimeoutSchedule>  $actions
     */
    public static function schedule(array $actions): self
    {
        if ($actions === [] || ! array_is_list($actions)) {
            throw new \InvalidArgumentException(
                'Expected a nonempty timeout schedule'
            );
        }

        $seen = [];
        $expiresAt = null;

        foreach ($actions as $action) {
            if (! $action instanceof TimeoutSchedule) {
                throw new \InvalidArgumentException(
                    'Invalid timeout action'
                );
            }

            if (isset($seen[$action->id])) {
                throw new \InvalidArgumentException(
                    'Duplicate timeout action ID'
                );
            }

            $seen[$action->id] = true;

            if ($action->type === TimeoutActionType::EXPIRE) {
                if ($expiresAt !== null) {
                    throw new \InvalidArgumentException(
                        'Only one expiry deadline is supported'
                    );
                }

                $expiresAt = $action->afterSeconds;
            }
        }

        if ($expiresAt !== null) {
            foreach ($actions as $action) {
                if (
                    $action->type !== TimeoutActionType::EXPIRE &&
                    $action->afterSeconds >= $expiresAt
                ) {
                    throw new \InvalidArgumentException(
                        'Expiry must occur after all '
                        .'nonterminal timeout actions'
                    );
                }
            }
        }

        $sorted = $actions;

        usort(
            $sorted,
            fn (TimeoutSchedule $a, TimeoutSchedule $b): int => ($a->afterSeconds <=> $b->afterSeconds)
                ?: strcmp($a->id, $b->id)
        );

        return new self($sorted);
    }

    /** @return list<TimeoutSchedule> */
    public function actions(): array
    {
        return $this->actions;
    }
}
