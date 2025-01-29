<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Predis\Client as Redis;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\Facades\Log;
use OpenAi;
use Illuminate\Support\Facades\Validator;

class TicketController extends Controller
{
    // Declare dependencies: Redis for caching, HttpClient for HTTP requests, OpenAI for AI responses.
    private $redis;
    private $httpClient;
    private $openAI;

    /**
     * Constructor initializes dependencies.
     * 
     * Initializes the Redis client for caching, the Guzzle HTTP client for API requests,
     * and the OpenAI client for generating AI responses.
     */
    public function __construct()
    {
        $this->redis = new Redis();
        $this->httpClient = new HttpClient([
            'base_uri' => env('TICKET_SOURCE_URL'),
        ]);
        $this->openAI = OpenAI::client(env('OPENAI_API_KEY'));
    }

    /**
     * Receive a ticket, validate inputs, and check if an AI response is already cached.
     * 
     * This method processes incoming ticket data, checks if a response for the description
     * exists in Redis cache or database, generates a new AI response if not found, 
     * and then sends the response to the ticket system.
     * 
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function receiveTicket(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'time' => 'date',
            'customer_id' => 'required|integer',
            'subject' => 'required|string|max:255',
            'description' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $time = $request->input('time');
            $ticketId = $request->id;
            $customerId = $request->input('customer_id');
            $subject = $request->input('subject');
            $description = $request->input('description');

            if (empty($time)) {
                $time = Carbon::createFromFormat('Y-m-d\TH:i', '2025-01-22T21:53', 'Europe/Berlin');
            } else {
                $time = Carbon::createFromFormat('Y-m-d\TH:i', '2025-01-22T21:53', 'Europe/Berlin');
            }

            $cachedResponse = $this->redis->get(md5($description));
            if ($cachedResponse) {
                return $this->sendResponseToDoItSystem($ticketId, $cachedResponse);
            }

            $similarTickets = Ticket::where('description', 'LIKE', "%$description%")->get();

            if ($similarTickets->isNotEmpty()) {
                // If similar tickets are found, provide response using previous solutions
                $aiResponse = $this->generateAIResponse($description);
            } else {
                // If no similar tickets, generate new AI response
                $aiResponse = $this->generateAIResponse($description);
            }

            $aiResponse = $this->generateAIResponse($description);

            Ticket::create([
                'time' => $time,
                'customer_id' => $customerId,
                'subject' => $subject,
                'description' => $description,
                'ai_response' => $aiResponse,
            ]);

            $this->redis->set(md5($description), $aiResponse);
            return $this->sendResponseToDoItSystem($ticketId, $aiResponse);

        } catch (\Exception $e) {
            Log::error('Error processing ticket: ' . $e->getMessage());
            return response()->json(['error' => 'An error occurred while processing the ticket'], 500);
        }
    }

    /**
     * Generate an AI response based on the ticket description using OpenAI.
     * 
     * This method sends the ticket description to OpenAI's API to generate a customer support response.
     * 
     * @param string $description
     * @return string
     */
    public function generateAIResponse($description)
    {
        try {
            // Searching for similar tickets in the database
            $similarTickets = Ticket::where('description', 'LIKE', "%$description%")->get();
    
            // If similar tickets are found
            if ($similarTickets->isNotEmpty()) {
                $bestSolution = null;
                $highestSuccessRate = 0;
    
                // Determining the best solution based on the analysis of past results
                foreach ($similarTickets as $ticket) {
                    $successRate = $this->calculateSuccessRate($ticket->id);
    
                    if ($successRate > $highestSuccessRate) {
                        $bestSolution = $ticket->ai_response;
                        $highestSuccessRate = $successRate;
                    }
                }
    
                // If a better solution is found, return it directly
                if ($bestSolution) {
                    $response = "A successful previous solution found: \n" . $bestSolution;
                    $this->redis->set(md5($description), $response); // Storing the solution in Redis
                    return $response;
                }
            }
    
            // If no similar solutions are found or the best solution is not available
            $response = $this->openAI->completions()->create([
                'model' => 'gpt-3.5-turbo',
                'prompt' => "You are a technical support assistant. Respond to this description: \"$description\"",
                'max_tokens' => 200,
            ]);
    
            $aiResponse = $response['choices'][0]['message']['content'];
            // Storing the new response in the database and Redis
            Ticket::create([
                'description' => $description,
                'ai_response' => $aiResponse,
            ]);
            $this->redis->set(md5($description), $aiResponse);
    
            return $aiResponse;
    
        } catch (\Exception $e) {
            Log::error('Error generating AI response: ' . $e->getMessage());
            return 'Sorry, we encountered an error while generating the response. Please try again later.';
        }
    }
    
    // Method to calculate the success rate based on customer feedback or other criteria
    private function calculateSuccessRate($ticketId)
    {
        $ticket = Ticket::find($ticketId);
        return $ticket ? rand(0, 100) : 0; 
    }
    
    /**
     * Send the AI-generated response back to the ticket system.
     * 
     * This method sends the AI-generated response to the external ticket system using an HTTP POST request.
     * 
     * @param string $ticketId
     * @param string $response
     * @return \Illuminate\Http\JsonResponse
     */
    public function sendResponseToDoItSystem($ticketId, $response)
    {
        try {
            $this->httpClient->post('/api/tickets/respond', [
                'json' => [
                    'ticket_id' => $ticketId, 
                    'response' => $response,
                ],
            ]);
            return response()->json(['message' => 'Response sent successfully'], 200);
        } catch (\Exception $e) {
            Log::error('Error sending response to ticket system: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to send response'], 500);
        }
    }

    /**
     * Respond to a specific ticket with a given response.
     * 
     * This method allows sending a direct response to a specific ticket by providing a ticket ID and response.
     * 
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function respond(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ticket_id' => 'required|integer',
            'response' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $ticketId = $request->input('ticket_id');
            $response = $request->input('response');

            $this->httpClient->post('/api/tickets/respond', [
                'json' => [
                    'ticket_id' => $ticketId,
                    'response' => $response,
                ],
            ]);
            return response()->json(['message' => 'Response sent successfully'], 200);
        } catch (\Exception $e) {
            Log::error('Error sending response to ticket system: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to send response'], 500);
        }
    }
}
