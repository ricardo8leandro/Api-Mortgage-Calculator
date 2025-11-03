<?php
if (!defined('ABSPATH')) { exit; }

class MCA_Utils {

    // Authorization header helpers
    public static function get_authorization_header(): ?string {
        if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            return trim((string) $_SERVER['HTTP_AUTHORIZATION']);
        }
        if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            return trim((string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        }
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            foreach ($headers as $key => $value) {
                if (strtolower($key) === 'authorization') {
                    return trim((string) $value);
                }
            }
        }
        return null;
    }

    public static function extract_bearer_from_header(?string $auth_header): ?string {
        if (!is_string($auth_header)) {
            return null;
        }
        if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $auth_header, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    /**
     * Get asset version for cache busting.
     * 
     * Uses file modification time as version for cache invalidation
     * or falls back to plugin version if file doesn't exist.
     * 
     * @param string $relative_path Path relative to plugin directory.
     * @return string Version string for the asset.
     */
    public static function asset_version(string $relative_path): string {
        $path = MCA_PLUGIN_DIR . ltrim($relative_path, '/');
        return file_exists($path) ? (string) filemtime($path) : MCA_VERSION;
    }

    // Financial calculation
    public static function calc_monthly_payment(float $P, float $monthly_rate, int $n): float {
        if ($n <= 0) { return 0.0; }
        if ($monthly_rate == 0.0) { return $P / $n; }
        $pow = pow(1 + $monthly_rate, $n);
        $den = $pow - 1.0;
        if (abs($den) < 1e-12) { return $P / $n; }
        return $P * ($monthly_rate * $pow) / $den;
    }

    /**
     * Parse and validate mortgage calculation input parameters.
     * 
     * Validates loan amount, duration (years or months), interest rate,
     * and loan type. Returns validated data or WP_Error with detailed
     * validation errors following standardized format.
     * 
     * @param WP_REST_Request $request The REST request containing JSON parameters.
     * @return array|WP_Error Array of validated parameters [P, n, annual_rate, monthly_rate, type] or validation error.
     */
    public static function parse_and_validate_input(WP_REST_Request $request) {
        $data = $request->get_json_params();
        if (!is_array($data)) { $data = []; }
        $errors = [];

        if (!array_key_exists('loan_amount', $data)) {
            $errors['loan_amount'] = __('Campo obrigatório: loan_amount (number).', 'mortgage-calculator-api');
        } else {
            $loan_amount = filter_var($data['loan_amount'], FILTER_VALIDATE_FLOAT);
            if ($loan_amount === false || $loan_amount <= 0) {
                $errors['loan_amount'] = __('loan_amount deve ser um número maior que 0.', 'mortgage-calculator-api');
            }
        }

        $has_years  = array_key_exists('duration_years', $data);
        $has_months = array_key_exists('duration_months', $data);
        if (!$has_years && !$has_months) {
            $errors['duration'] = __('Forneça duration_years (integer) OU duration_months (integer).', 'mortgage-calculator-api');
        }
        $duration_months = null;
        if ($has_months) {
            $dm = filter_var($data['duration_months'], FILTER_VALIDATE_INT);
            if ($dm === false || $dm <= 0) {
                $errors['duration_months'] = __('duration_months deve ser inteiro maior que 0.', 'mortgage-calculator-api');
            } else {
                $duration_months = (int) $dm;
            }
        } elseif ($has_years) {
            $dy = filter_var($data['duration_years'], FILTER_VALIDATE_INT);
            if ($dy === false || $dy <= 0) {
                $errors['duration_years'] = __('duration_years deve ser inteiro maior que 0.', 'mortgage-calculator-api');
            } else {
                $duration_months = (int) $dy * 12;
            }
        }

        if (!array_key_exists('type', $data)) {
            $errors['type'] = __('Campo obrigatório: type ("fixed" ou "variable").', 'mortgage-calculator-api');
        } else {
            $type = is_string($data['type']) ? strtolower(trim($data['type'])) : '';
            if (!in_array($type, ['fixed', 'variable'], true)) {
                $errors['type'] = __('type deve ser "fixed" ou "variable".', 'mortgage-calculator-api');
            }
        }

        $annual_rate = null;
        if (empty($errors['type'])) {
            if ($type === 'fixed') {
                if (!array_key_exists('rate', $data)) {
                    $errors['rate'] = __('Campo obrigatório para type="fixed": rate (TAN, em %).', 'mortgage-calculator-api');
                } else {
                    $rate = filter_var($data['rate'], FILTER_VALIDATE_FLOAT);
                    if ($rate === false || $rate < 0) {
                        $errors['rate'] = __('rate deve ser um número >= 0 (em %).', 'mortgage-calculator-api');
                    } else {
                        $annual_rate = (float) $rate;
                    }
                }
            } else {
                $needIdx = !array_key_exists('index_rate', $data);
                $needSpr = !array_key_exists('spread', $data);
                if ($needIdx) { $errors['index_rate'] = __('Campo obrigatório para type="variable": index_rate (em %).', 'mortgage-calculator-api'); }
                if ($needSpr) { $errors['spread'] = __('Campo obrigatório para type="variable": spread (em %).', 'mortgage-calculator-api'); }

                if (!$needIdx) {
                    $index_rate = filter_var($data['index_rate'], FILTER_VALIDATE_FLOAT);
                    if ($index_rate === false) {
                        $errors['index_rate'] = __('index_rate deve ser um número (em %).', 'mortgage-calculator-api');
                    }
                }
                if (!$needSpr) {
                    $spread = filter_var($data['spread'], FILTER_VALIDATE_FLOAT);
                    if ($spread === false) {
                        $errors['spread'] = __('spread deve ser um número (em %).', 'mortgage-calculator-api');
                    }
                }
                if (!isset($errors['index_rate']) && !isset($errors['spread'])) {
                    $annual_rate = (float) $index_rate + (float) $spread;
                }
            }
        }

        if (!empty($errors)) {
            return new WP_Error('mca_validation_error', __('Erros de validação.', 'mortgage-calculator-api'), ['status' => 400, 'errors' => $errors]);
        }

        $P  = isset($loan_amount) ? (float) $loan_amount : 0.0;
        $n  = isset($duration_months) ? (int) $duration_months : 0;
        $ar = isset($annual_rate) ? (float) $annual_rate : 0.0;
        $ir = ($ar / 100.0) / 12.0;

        return [$P, $n, $ar, $ir, $type];
    }

    /**
     * Check if client wants CSV format response.
     * 
     * Checks both 'format' parameter and HTTP Accept header
     * to determine if CSV format is requested.
     * 
     * @param WP_REST_Request $request The REST request object.
     * @return bool True if CSV format is requested, false otherwise.
     */
    public static function wants_csv(WP_REST_Request $request): bool {
        $want_format = $request->get_param('format');
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? strtolower($_SERVER['HTTP_ACCEPT']) : '';
        return (is_string($want_format) && strtolower($want_format) === 'csv') || (is_string($accept) && strpos($accept, 'text/csv') !== false);
    }

    /* ===========================
       HMAC token (stateless signed token)
    ============================ */

    /**
     * Get or generate HMAC secret for token signing.
     * 
     * Retrieves the secret from database or generates a new one
     * using cryptographically secure random bytes.
     * 
     * @return string The HMAC secret key (64 characters).
     */
    public static function get_hmac_secret(): string {
        $key = get_option('mca_hmac_secret', '');
        if (!is_string($key) || $key === '') {
            try {
                $key = bin2hex(random_bytes(32));
            } catch (Exception $e) {
                $key = wp_generate_password(64, true, true);
            }
            update_option('mca_hmac_secret', $key, false);
        }
        return $key;
    }

    /**
     * Create a signed HMAC token for secure API access.
     * 
     * Creates a stateless token containing payload data with timestamp
     * and HMAC signature for verification without database lookups.
     * 
     * @param array $payload Data to include in token (endpoints, post_id, etc.).
     * @return string Base64-encoded signed token.
     */
    public static function create_signed_token(array $payload): string {
        $payload['ts'] = time();
        $json = wp_json_encode($payload);
        $b64 = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        $secret = self::get_hmac_secret();
        $sig = hash_hmac('sha256', $b64, $secret);
        return $b64 . '.' . $sig;
    }

    public static function verify_signed_token(string $token, int $max_age_seconds = 600) {
        if (strpos($token, '.') === false) {
            return new WP_Error('mca_invalid_token_format', __('Formato de token inválido', 'mortgage-calculator-api'), ['status'=>403]);
        }
        list($b64, $sig) = explode('.', $token, 2);
        $secret = get_option('mca_hmac_secret', '');
        if (!$secret) {
            return new WP_Error('mca_no_secret', __('Secret não configurado', 'mortgage-calculator-api'), ['status'=>500]);
        }
        $expected = hash_hmac('sha256', $b64, $secret);
        if (!hash_equals($expected, $sig)) {
            return new WP_Error('mca_bad_signature', __('Assinatura inválida', 'mortgage-calculator-api'), ['status'=>403]);
        }
        $json = base64_decode(strtr($b64, '-_', '+/'));
        $payload = json_decode($json, true);
        if (!is_array($payload) || empty($payload['ts'])) {
            return new WP_Error('mca_bad_payload', __('Payload inválido', 'mortgage-calculator-api'), ['status'=>403]);
        }
        $ts = (int) $payload['ts'];
        if (abs(time() - $ts) > $max_age_seconds) {
            return new WP_Error('mca_token_expired', __('Token expirado', 'mortgage-calculator-api'), ['status'=>403]);
        }
        return $payload;
    }

    /**
     * Formata um WP_Error (especialmente erros de validação com 'errors' em data)
     * em uma resposta REST JSON consistente.
     *
     * Exemplo de corpo:
     * {
     *   "code": "mca_validation_error",
     *   "message": "Erros de validação.",
     *   "errors": { "loan_amount": "Campo obrigatório" },
     *   "status": 400
     * }
     *
     * Retorna WP_REST_Response já com o status adequado.
     */
    public static function format_wp_error_response(WP_Error $err): WP_REST_Response {
        $code = $err->get_error_code();
        $message = $err->get_error_message();
        $data = $err->get_error_data();

        $status = 400;
        $errors = null;

        if (is_array($data)) {
            if (isset($data['status']) && is_int($data['status'])) {
                $status = $data['status'];
            }
            if (isset($data['errors']) && is_array($data['errors'])) {
                $errors = $data['errors'];
            }
        }

        $body = [
            'code'    => $code,
            'message' => $message,
            'status'  => $status,
        ];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        $response = new WP_REST_Response($body, $status);
        $response->set_headers(['Content-Type' => 'application/json; charset=UTF-8']);
        return $response;
    }
}