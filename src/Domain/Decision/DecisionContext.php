<?php

namespace Tetranyble\Approval\Domain\Decision;

class DecisionContext
{
    /**
     * @param  array<string|int, int>  $eligibleWeights
     * @param  array<string|int, Vote>  $votes
     */
    public function __construct(
        public array $eligibleWeights,
        public array $votes,
    ) {
        foreach ($eligibleWeights as $id => $weight) {
            if (
                (! is_string($id) && ! is_int($id)) ||
                trim((string) $id) === '' ||
                ! is_int($weight) ||
                $weight < 1
            ) {
                throw new \InvalidArgumentException(
                    'Invalid eligible voter or weight'
                );
            }
        }

        foreach ($votes as $id => $vote) {
            if (
                ! array_key_exists($id, $eligibleWeights) ||
                ! $vote instanceof Vote
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or ineligible vote'
                );
            }
        }
    }

    public function eligibleCount(): int
    {
        return count($this->eligibleWeights);
    }

    public function approvedCount(): int
    {
        return count(array_filter(
            $this->votes,
            fn (Vote $vote) => $vote === Vote::APPROVE
        ));
    }

    public function pendingCount(): int
    {
        return $this->eligibleCount()
            - count($this->votes);
    }

    public function approvedWeight(): int
    {
        $sum = 0;

        foreach ($this->votes as $id => $vote) {
            if ($vote === Vote::APPROVE) {
                $sum += $this->eligibleWeights[$id];
            }
        }

        return $sum;
    }

    public function pendingWeight(): int
    {
        $sum = 0;

        foreach ($this->eligibleWeights as $id => $weight) {
            if (! array_key_exists($id, $this->votes)) {
                $sum += $weight;
            }
        }

        return $sum;
    }
}
