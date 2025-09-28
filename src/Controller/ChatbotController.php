<?php

namespace App\Controller;

use App\Service\GeminiChatService; // We will create this service next
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface; // For logging errors

class ChatbotController extends AbstractController
{
    private GeminiChatService $geminiChatService;
    private LoggerInterface $logger;

    public function __construct(GeminiChatService $geminiChatService, LoggerInterface $logger)
    {
        $this->geminiChatService = $geminiChatService;
        $this->logger = $logger;
    }

    #[Route('/api/chatbot/message', name: 'api_chatbot_message', methods: ['POST'])]
    public function handleMessage(Request $request): JsonResponse
    {
        // 1. Get data from the frontend request
        $data = json_decode($request->getContent(), true);
        $userMessage = $data['message'] ?? null;
        // Optionally get history if you implement it on the frontend
        $history = $data['history'] ?? [];

        if (!$userMessage) {
            return new JsonResponse(['error' => 'No message provided'], Response::HTTP_BAD_REQUEST);
        }

        try {
            // 2. Call the service to interact with Gemini
            $response = $this->geminiChatService->sendMessage($userMessage, $history);

            // 3. Return Gemini's response to the frontend
            return new JsonResponse(['reply' => $response]);

        } catch (\Exception $e) {
            // Log the error for debugging
            $this->logger->error('Gemini API error: ' . $e->getMessage(), ['exception' => $e]);

            // Return a generic error message to the frontend
            return new JsonResponse(
                ['error' => 'Sorry, I encountered an error. Please try again later.'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }
}