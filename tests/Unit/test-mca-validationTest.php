<?php
/**
 * Tests for parse_and_validate_input behaviour (success and failure cases)
 */

class MCA_Validation_Test extends WP_UnitTestCase {

    public function test_missing_loan_amount_returns_wp_error() {
        $req = new WP_REST_Request('POST', '/');
        $req->set_body_params([
            'duration_years' => 10,
            'type' => 'fixed',
            'rate' => 3.0,
        ]);

        $res = MCA_Utils::parse_and_validate_input($req);
        $this->assertTrue( is_wp_error($res) );
        $this->assertEquals( 'mca_validation_error', $res->get_error_code() );
        $data = $res->get_error_data();
        $this->assertArrayHasKey('errors', $data);
        $this->assertArrayHasKey('loan_amount', $data['errors']);
    }

    public function test_invalid_type_returns_error() {
        $req = new WP_REST_Request('POST', '/');
        $req->set_body_params([
            'loan_amount' => 100000,
            'duration_years' => 20,
            'type' => 'unknown',
        ]);

        $res = MCA_Utils::parse_and_validate_input($req);
        $this->assertTrue( is_wp_error($res) );
        $this->assertArrayHasKey('type', $res->get_error_data()['errors']);
    }

    public function test_fixed_type_requires_rate() {
        $req = new WP_REST_Request('POST', '/');
        $req->set_body_params([
            'loan_amount' => 100000,
            'duration_months' => 240,
            'type' => 'fixed',
            // no rate
        ]);

        $res = MCA_Utils::parse_and_validate_input($req);
        $this->assertTrue( is_wp_error($res) );
        $this->assertArrayHasKey('rate', $res->get_error_data()['errors']);
    }

    public function test_variable_type_requires_index_and_spread() {
        $req = new WP_REST_Request('POST', '/');
        $req->set_body_params([
            'loan_amount' => 100000,
            'duration_years' => 15,
            'type' => 'variable',
            'index_rate' => 1.0,
            // missing spread
        ]);

        $res = MCA_Utils::parse_and_validate_input($req);
        $this->assertTrue( is_wp_error($res) );
        $this->assertArrayHasKey('spread', $res->get_error_data()['errors']);
    }

    public function test_valid_fixed_input_returns_parsed_values() {
        $req = new WP_REST_Request('POST', '/');
        $req->set_body_params([
            'loan_amount' => 50000,
            'duration_years' => 5,
            'type' => 'fixed',
            'rate' => 2.5,
        ]);

        $res = MCA_Utils::parse_and_validate_input($req);
        $this->assertIsArray($res);
        list($P, $n, $ar, $ir, $type) = $res;
        $this->assertEquals(50000.0, $P);
        $this->assertEquals(60, $n);
        $this->assertEquals(2.5, $ar);
        $this->assertEquals('fixed', $type);
    }
}