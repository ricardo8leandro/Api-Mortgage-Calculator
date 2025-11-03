<?php
/**
 * Tests for MCA_Utils: calculation formula, HMAC token and error formatting.
 *
 * These tests require the WordPress testing environment (WP_UnitTestCase).
 */

class MCA_Utils_Test extends WP_UnitTestCase {

    public function test_calc_monthly_payment_known_values() {
        // Example used elsewhere: P = 200000, annual_rate = 3.0%, n = 360
        $P = 200000.0;
        $annual = 3.0;
        $monthly_rate = ($annual / 100.0) / 12.0;
        $n = 360;

        $M = MCA_Utils::calc_monthly_payment($P, $monthly_rate, $n);

        // Expected value approximate (as used in README/examples): 843.21
        $this->assertGreaterThan(840.0, $M);
        $this->assertLessThan(846.0, $M);

        // More strict assertion: round to 2 decimals equals 843.21
        $this->assertEquals( '843.21', number_format((float)$M, 2, '.', '') );
    }

    public function test_calc_monthly_payment_zero_rate() {
        $P = 120000.0;
        $monthly_rate = 0.0;
        $n = 120;
        $M = MCA_Utils::calc_monthly_payment($P, $monthly_rate, $n);
        $this->assertEquals( 1000.0, $M );
    }

    public function test_create_and_verify_signed_token() {
        // Ensure secret exists
        $secret = MCA_Utils::get_hmac_secret();
        $this->assertNotEmpty( $secret );

        $payload = ['foo' => 'bar', 'post_id' => 123];
        $token = MCA_Utils::create_signed_token($payload);
        $this->assertIsString( $token );
        $this->assertNotEmpty( $token );

        $verified = MCA_Utils::verify_signed_token($token, 10 * MINUTE_IN_SECONDS);
        $this->assertIsArray( $verified );
        $this->assertArrayHasKey('foo', $verified);
        $this->assertEquals('bar', $verified['foo']);
        $this->assertArrayHasKey('ts', $verified);
    }

    public function test_verify_signed_token_expired() {
        $payload = ['x' => 'y'];
        $token = MCA_Utils::create_signed_token($payload);

        // Force expiry by using a max_age_seconds = -1 (always expired)
        $result = MCA_Utils::verify_signed_token($token, -1);
        $this->assertTrue( is_wp_error($result) );
        $this->assertEquals( 'mca_token_expired', $result->get_error_code() );
    }

    public function test_format_wp_error_response_structure() {
        $errors_map = [
            'loan_amount' => 'Campo obrigatório',
            'duration_years' => 'Integer esperado',
        ];
        $wp_err = new WP_Error('mca_validation_error', 'Erros de validação.', ['status' => 400, 'errors' => $errors_map]);

        $resp = MCA_Utils::format_wp_error_response($wp_err);

        $this->assertInstanceOf('WP_REST_Response', $resp);
        $this->assertEquals(400, $resp->get_status());

        $data = $resp->get_data();
        $this->assertArrayHasKey('code', $data);
        $this->assertEquals('mca_validation_error', $data['code']);
        $this->assertArrayHasKey('message', $data);
        $this->assertArrayHasKey('errors', $data);
        $this->assertEquals( $errors_map, $data['errors'] );
    }
}