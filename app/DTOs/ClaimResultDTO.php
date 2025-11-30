<?php

namespace App\DTOs;

/**
 * Data Transfer Object for claim attempt result.
 */
readonly class ClaimResultDTO
{
    public function __construct(
        public bool $success,
        public ?string $reason = null,
        public ?string $message = null,
        public ?RewardDTO $reward = null,
    ) {}

    public static function success(RewardDTO $reward): self
    {
        return new self(
            success: true,
            reward: $reward,
        );
    }

    public static function failure(string $reason, string $message): self
    {
        return new self(
            success: false,
            reason: $reason,
            message: $message,
        );
    }

    public function toArray(): array
    {
        if ($this->success) {
            return [
                'success' => true,
                'reward' => $this->reward->toArray(),
            ];
        }

        return [
            'success' => false,
            'reason' => $this->reason,
            'message' => $this->message,
        ];
    }
}
