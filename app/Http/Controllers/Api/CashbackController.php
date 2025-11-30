<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CashbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class CashbackController extends Controller
{
    public function __construct(
        private readonly CashbackService $cashbackService
    ) {}

    #[OA\Post(
        path: "/api/play",
        summary: "Attempt to claim a cashback reward",
        description: "User makes a transaction to try to win a cashback reward. Only available during campaign hours (09:00-20:00). One reward per user per day.",
        tags: ["Cashback"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(
                name: "Accept-Language",
                in: "header",
                description: "Language for partner names (en, de)",
                required: false,
                schema: new OA\Schema(type: "string", enum: ["en", "de"], default: "en")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Reward claimed successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: true),
                        new OA\Property(property: "message", type: "string", example: "Congratulations! You won a reward!"),
                        new OA\Property(
                            property: "reward",
                            type: "object",
                            properties: [
                                new OA\Property(property: "prize_name", type: "string", example: "Prize name 40 en"),
                                new OA\Property(property: "prize_code", type: "string", example: "pr40-1"),
                                new OA\Property(property: "partner_name", type: "string", example: "TechMart"),
                                new OA\Property(property: "partner_url", type: "string", example: "https://techmart.example.com")
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 400,
                description: "Campaign not active or outside hours",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: false),
                        new OA\Property(property: "reason", type: "string", enum: ["no_campaign", "outside_hours"]),
                        new OA\Property(property: "message", type: "string")
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: "Unauthenticated"
            ),
            new OA\Response(
                response: 409,
                description: "Already claimed today",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: false),
                        new OA\Property(property: "reason", type: "string", example: "already_claimed"),
                        new OA\Property(property: "message", type: "string", example: "You have already claimed a reward today.")
                    ]
                )
            ),
            new OA\Response(
                response: 410,
                description: "No rewards left",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: false),
                        new OA\Property(property: "reason", type: "string", example: "no_rewards_left"),
                        new OA\Property(property: "message", type: "string", example: "All rewards for today have been claimed.")
                    ]
                )
            )
        ]
    )]
    public function play(Request $request): JsonResponse
    {
        $result = $this->cashbackService->attemptClaim($request->user());

        if ($result->success) {
            return response()->json([
                'success' => true,
                'message' => 'Congratulations! You won a reward!',
                'reward' => $result->reward->toArray(),
            ]);
        }

        return response()->json([
            'success' => false,
            'reason' => $result->reason,
            'message' => $result->message,
        ], $this->getStatusCodeForReason($result->reason));
    }

    #[OA\Get(
        path: "/api/status",
        summary: "Check campaign and reward status",
        description: "Returns current campaign status, remaining rewards, and user's claimed reward for today if any.",
        tags: ["Cashback"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(
                name: "Accept-Language",
                in: "header",
                description: "Language for partner names (en, de)",
                required: false,
                schema: new OA\Schema(type: "string", enum: ["en", "de"], default: "en")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Campaign status",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "campaign_active", type: "boolean", example: true),
                        new OA\Property(property: "within_hours", type: "boolean", example: true),
                        new OA\Property(property: "rewards_remaining", type: "integer", example: 45),
                        new OA\Property(property: "already_claimed_today", type: "boolean", example: false),
                        new OA\Property(
                            property: "today_reward",
                            type: "object",
                            nullable: true,
                            properties: [
                                new OA\Property(property: "prize_name", type: "string"),
                                new OA\Property(property: "prize_code", type: "string"),
                                new OA\Property(property: "partner_name", type: "string"),
                                new OA\Property(property: "partner_url", type: "string"),
                                new OA\Property(property: "claimed_at", type: "string", format: "date-time")
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(response: 401, description: "Unauthenticated")
        ]
    )]
    public function status(Request $request): JsonResponse
    {
        $status = $this->cashbackService->getStatus($request->user());

        return response()->json($status->toArray());
    }

    private function getStatusCodeForReason(string $reason): int
    {
        return match ($reason) {
            'no_campaign', 'outside_hours' => 400,
            'already_claimed' => 409,
            'no_rewards_left' => 410,
            default => 500,
        };
    }
}
