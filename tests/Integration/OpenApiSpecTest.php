<?php
use PHPUnit\Framework\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

final class OpenApiSpecTest extends TestCase
{
    private ?Client $client = null;
    private string $baseUrl = '';
    private string $bearerToken = '';

    protected function setUp(): void
    {
        $this->baseUrl = getenv('DEFAULT_API_URL') ?: '';
        $this->bearerToken = getenv('API_BEARER_TOKEN') ?: '';

        if (empty($this->baseUrl)) {
            $this->markTestSkipped('DEFAULT_API_URL not defined; OpenAPI tests skipped.');
        }

        $this->client = new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => 10.0,
            'http_errors' => false,
        ]);
    }

    public function test_openapi_json_contains_required_paths()
    {
        if (empty($this->baseUrl)) {
            $this->markTestSkipped('DEFAULT_API_URL not defined; OpenAPI test skipped.');
        }

        // Common locations where JSON may be exposed
        $candidates = [
            '/api/mortgage/docs/openapi.json',
            '/api/mortgage/openapi.json',
            
            '/api/mortgage/openapi.json',
            
            '/api/mortgage/docs/swagger.json',
            '/api/mortgage/docs/openapi.yaml',
            '/api/mortgage/docs'
        ];

        $spec = null;
        $okPath = null;
        foreach ($candidates as $path) {
            $res = $this->client->get($path, ['headers' => ['Accept' => 'application/json']]);
            $status = $res->getStatusCode();
            if ($status === 200) {
                $contentType = $res->getHeaderLine('Content-Type');
                $body = (string)$res->getBody();
                // Try to decode JSON
                $decoded = json_decode($body, true);
                if (json_last_error() === JSON_ERROR_NONE && isset($decoded['paths'])) {
                    $spec = $decoded;
                    $okPath = $path;
                    break;
                }
            }
        }

        $this->assertNotNull($spec, 'OpenAPI JSON not found or does not contain "paths". Ensure the OpenAPI JSON is exposed (e.g., /api/mortgage/docs/openapi.json).');

        // Check that the required endpoints appear in the paths (either bare or with leading slash)
        $paths = array_keys($spec['paths']);
        $normalized = array_map(function ($p) {
            return rtrim($p, '/');
        }, $paths);

        $hasCalculate = false;
        $hasSchedule = false;
        foreach ($normalized as $p) {
            if (strpos($p, '/api/mortgage/calculate') !== false) $hasCalculate = true;
            if (strpos($p, '/api/mortgage/schedule') !== false) $hasSchedule = true;
        }

        $this->assertTrue($hasCalculate, "OpenAPI spec ($okPath) must declare path /api/mortgage/calculate");
        $this->assertTrue($hasSchedule, "OpenAPI spec ($okPath) must declare path /api/mortgage/schedule");
    }
}
