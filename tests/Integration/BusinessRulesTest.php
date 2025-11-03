<?php
use PHPUnit\Framework\TestCase;
use GuzzleHttp\Client;

final class BusinessRulesTest extends TestCase
{
    private ?Client $client = null;
    private string $baseUrl = '';
    private string $bearerToken = '';

    protected function setUp(): void
    {
        $this->baseUrl = getenv('DEFAULT_API_URL') ?: '';
        $this->bearerToken = getenv('API_BEARER_TOKEN') ?: '';

        if (empty($this->baseUrl)) {
            $this->markTestSkipped('DEFAULT_API_URL not defined; business rules tests skipped.');
        }

        $this->client = new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => 10.0,
            'http_errors' => false,
        ]);
    }

    public function test_ltv_above_90_percent_returns_422()
    {
        if (empty($this->baseUrl)) {
            $this->markTestSkipped('DEFAULT_API_URL not defined; LTV test skipped.');
        }

        // property_value 100000, down_payment 5000 -> loan = 95_000 (95% LTV)
        $payload = [
            "property_value" => 100000,
            "down_payment" => 5000,
            "interest_rate" => 3.5,
            "term_in_years" => 20,
            "amortization" => "FRANCAIS"
        ];

        $headers = ['Content-Type' => 'application/json'];
        if (!empty($this->bearerToken)) {
            $headers['Authorization'] = 'Bearer ' . $this->bearerToken;
        }

        $res = $this->client->post('/api/mortgage/calculate', [
            'headers' => $headers,
            'json' => $payload
        ]);

        $status = $res->getStatusCode();
        $this->assertEquals(422, $status, 'LTV > 90% must return 422 Unprocessable Entity according to the spec.');
    }

    public function test_loan_amount_minimum_returns_422()
    {
        if (empty($this->baseUrl)) {
            $this->markTestSkipped('DEFAULT_API_URL not defined; loan_amount min test skipped.');
        }

        // Make loan_amount < 1000 by using small property_value and high down_payment
        // property_value 1500, down_payment 1000 => loan = 500 (< 1000)
        $payload = [
            "property_value" => 1500,
            "down_payment" => 1000,
            "interest_rate" => 3.0,
            "term_in_years" => 1,
            "amortization" => "FRANCAIS"
        ];

        $headers = ['Content-Type' => 'application/json'];
        if (!empty($this->bearerToken)) {
            $headers['Authorization'] = 'Bearer ' . $this->bearerToken;
        }

        $res = $this->client->post('/api/mortgage/calculate', [
            'headers' => $headers,
            'json' => $payload
        ]);

        $status = $res->getStatusCode();
        $this->assertEquals(422, $status, 'loan_amount < 1000 must return 422 Unprocessable Entity according to the spec.');
    }

    public function test_insurance_default_applies_when_omitted()
    {
        if (empty($this->baseUrl)) {
            $this->markTestSkipped('DEFAULT_API_URL not defined; insurance default test skipped.');
        }

        // Expectation: when insurance_rate omitted, default 0.25% annual should be applied.
        // We'll call calculate and verify amortization_schedule entries include 'insurance' > 0,
        // and that the monthly insurance approximately equals loan_amount * 0.25% / 12.
        $property_value = 300000;
        $down_payment = 60000;
        $loan = $property_value - $down_payment; // 240000
        $expected_monthly_insurance = ($loan * (0.25 / 100.0)) / 12.0;

        $payload = [
            "property_value" => $property_value,
            "down_payment" => $down_payment,
            "interest_rate" => 3.5,
            "term_in_years" => 30,
            "amortization" => "FRANCAIS"
            // insurance_rate omitted intentionally
        ];

        $headers = ['Content-Type' => 'application/json'];
        if (!empty($this->bearerToken)) {
            $headers['Authorization'] = 'Bearer ' . $this->bearerToken;
        }

        $res = $this->client->post('/api/mortgage/calculate', [
            'headers' => $headers,
            'json' => $payload
        ]);

        $status = $res->getStatusCode();
        $this->assertEquals(200, $status, 'Expected 200 OK when insurance omitted (service should apply default insurance_rate).');

        $body = json_decode((string)$res->getBody(), true);
        $this->assertIsArray($body, 'Response should be JSON object');
        $this->assertArrayHasKey('amortization_schedule', $body, 'Response must include amortization_schedule');

        $schedule = $body['amortization_schedule'];
        $this->assertIsArray($schedule);
        $this->assertNotEmpty($schedule, 'amortization_schedule should not be empty');

        // Check first entry has insurance field and its value approximates expected monthly insurance.
        $first = $schedule[0];
        $this->assertArrayHasKey('insurance', $first, 'Amortization entry must include insurance field when insurance applies.');
        $actual_insurance = (float)$first['insurance'];
        $this->assertEqualsWithDelta($expected_monthly_insurance, round($actual_insurance, 4), 0.05, 'Default insurance monthly mismatch (tolerance allowed).');
    }
}