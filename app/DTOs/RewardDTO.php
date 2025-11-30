<?php

namespace App\DTOs;

/**
 * Data Transfer Object for reward information.
 */
readonly class RewardDTO
{
    public function __construct(
        public string $prizeName,
        public string $prizeCode,
        public string $partnerName,
        public string $partnerUrl,
        public ?string $claimedAt = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            prizeName: $data['prize_name'],
            prizeCode: $data['prize_code'],
            partnerName: $data['partner_name'],
            partnerUrl: $data['partner_url'],
            claimedAt: $data['claimed_at'] ?? null,
        );
    }

    public function toArray(): array
    {
        $data = [
            'prize_name' => $this->prizeName,
            'prize_code' => $this->prizeCode,
            'partner_name' => $this->partnerName,
            'partner_url' => $this->partnerUrl,
        ];

        if ($this->claimedAt !== null) {
            $data['claimed_at'] = $this->claimedAt;
        }

        return $data;
    }
}
