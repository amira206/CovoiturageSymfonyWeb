<?php

namespace App\Service;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface; // To access .env vars
use Psr\Log\LoggerInterface;

class GeminiChatService
{
    private HttpClientInterface $httpClient;
    private string $apiKey;
    private string $apiUrl;
    private LoggerInterface $logger;

    public function __construct(
        ParameterBagInterface $params, // Inject ParameterBag
        LoggerInterface $logger,
        ?HttpClientInterface $httpClient = null // Allow injecting a specific client (optional)
    ) {
        $this->apiKey = $params->get('gemini_api_key'); // Get key from parameters (linked to .env)
        if (empty($this->apiKey)) {
            throw new \InvalidArgumentException('Gemini API key is not configured in environment variables (GEMINI_API_KEY).');
        }
        // Use the gemini-1.5-flash model endpoint (adjust if needed, e.g., gemini-pro)
        $this->apiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash-latest:generateContent?key=' . $this->apiKey;
        $this->httpClient = $httpClient ?? HttpClient::create();
        $this->logger = $logger;
    }

    /**
     * Sends a message to the Gemini API and returns the text response.
     *
     * @param string $userMessage The message from the user.
     * @param array $history Optional conversation history [{role: 'user'/'model', parts: [{text: '...'}]}]
     * @return string The text content of Gemini's reply.
     * @throws \Exception If the API call fails or returns an error structure.
     */
    public function sendMessage(string $userMessage, array $history = []): string
    {
        $payload = [
            'contents' => [],
            // Optional: Configure safety settings if needed
            // 'safetySettings' => [
            //     ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
            //     // Add more categories as needed
            // ],
            // Optional: Configure generation parameters
            // 'generationConfig' => [
            //     'temperature' => 0.7,
            //     'maxOutputTokens' => 1024,
            // ]
        ];

        // Add history to the payload
        foreach($history as $entry) {
            if(isset($entry['role']) && isset($entry['parts'])) {
                $payload['contents'][] = $entry;
            }
        }

        // Add the current user message
        $payload['contents'][] = [
            'role' => 'user',
            'parts' => [['text' => $userMessage]]
        ];

        $this->logger->debug('Sending payload to Gemini', ['payload' => $payload]); // Log payload for debugging (optional)


        try {
            $response = $this->httpClient->request('POST', $this->apiUrl, [
                'json' => $payload,
                'headers' => [
                    'Content-Type' => 'application/json',
                ]
            ]);

            $statusCode = $response->getStatusCode();
            $content = $response->toArray(); // Convert JSON response to PHP array

            $this->logger->debug('Received response from Gemini', ['statusCode' => $statusCode, 'content' => $content]); // Log response

            if ($statusCode !== 200) {
                $errorMessage = $content['error']['message'] ?? 'Unknown API error';
                throw new \RuntimeException("Gemini API error (HTTP $statusCode): $errorMessage");
            }

            // --- Navigate the Gemini response structure ---
            // Check if response indicates it was blocked
            if (!isset($content['candidates'][0]['content']['parts'][0]['text'])) {
                $blockReason = $content['promptFeedback']['blockReason'] ?? 'No content returned';
                $safetyRatings = $content['candidates'][0]['safetyRatings'] ?? null;
                $this->logger->warning('Gemini response blocked or empty', [
                    'reason' => $blockReason,
                    'safetyRatings' => $safetyRatings,
                    'fullResponse' => $content // Log full response if blocked
                ]);
                // Provide a safe fallback message
                return "I'm sorry, I cannot provide a response to that request due to safety guidelines.";
            }


            // Extract the text response
            $responseText = $content['candidates'][0]['content']['parts'][0]['text'] ?? '';

            return trim($responseText);

        } catch (\Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface $e) {
            $this->logger->error('Gemini transport error: ' . $e->getMessage(), ['exception' => $e]);
            throw new \RuntimeException('Could not connect to Gemini API.', 0, $e);
        } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface $e) {
            $this->logger->error('Gemini client error: ' . $e->getMessage(), ['exception' => $e]);
            throw new \RuntimeException('Error decoding or handling Gemini API response.', 0, $e);
        } catch (\Exception $e) {
            // Catch any other exceptions (like RuntimeException thrown above)
            $this->logger->error('General error in Gemini Service: ' . $e->getMessage(), ['exception' => $e]);
            throw $e; // Re-throw the exception to be caught by the controller
        }
    }
}