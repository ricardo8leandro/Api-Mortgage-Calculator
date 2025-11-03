<?php
if (!defined('ABSPATH')) { exit; }

class MCA_REST {

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    public static function register_routes() {

        register_rest_route('mortgage/v1', '/calculate', [
            'methods'             => 'POST',
            'permission_callback' => [__CLASS__, 'permission_bearer'],
            'callback'            => [__CLASS__, 'handle_calculate'],
        ]);

        register_rest_route('mortgage/v1', '/schedule', [
            'methods'             => 'POST',
            'permission_callback' => [__CLASS__, 'permission_bearer'],
            'callback'            => [__CLASS__, 'handle_schedule'],
            'args'                => [
                'format' => [
                    'description' => __('Formato da resposta: json (padrão) ou csv', 'mortgage-calculator-api'),
                    'type'        => 'string',
                    'required'    => false,
                    'enum'        => ['json', 'csv'],
                ],
            ],
        ]);

        // Públicos (Bloco): token assinado (HMAC) com fallback para nonce
        register_rest_route('mortgage/v1', '/block-calculate', [
            'methods'             => 'POST',
            'permission_callback' => [__CLASS__, 'permission_signed_or_nonce'],
            'callback'            => [__CLASS__, 'handle_calculate'],
        ]);

        register_rest_route('mortgage/v1', '/block-schedule', [
            'methods'             => 'POST',
            'permission_callback' => [__CLASS__, 'permission_signed_or_nonce'],
            'callback'            => [__CLASS__, 'handle_schedule'],
            'args'                => [
                'format' => [
                    'description' => __('Formato da resposta: json (padrão) ou csv', 'mortgage-calculator-api'),
                    'type'        => 'string',
                    'required'    => false,
                    'enum'        => ['json', 'csv'],
                ],
            ],
        ]);

        // OpenAPI JSON
        register_rest_route('mortgage/v1', '/openapi', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => [__CLASS__, 'openapi_json'],
        ]);

        // REST docs redirect
        register_rest_route('mortgage/v1', '/docs', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => function () {
                $friendly = home_url('/api/mortgage/docs');
                $res = new WP_REST_Response('', 302);
                $res->set_headers(['Location' => $friendly]);
                return $res;
            },
        ]);
    }

    /**
     * Permission callback for Bearer token authentication.
     * 
     * Validates the Authorization header against stored token hash.
     * Used for private API endpoints (/calculate, /schedule).
     * 
     * @param WP_REST_Request $request The REST request object.
     * @return bool|WP_Error True if valid token, WP_Error otherwise.
     */
    public static function permission_bearer(WP_REST_Request $request) {
        $token_hash = get_option(MCA_OPTION_TOKEN_HASH, '');
        if (empty($token_hash)) {
            return new WP_Error('mca_token_not_configured', __('Token de API não configurado. Gere um token no admin.', 'mortgage-calculator-api'), ['status' => 401]);
        }
        $auth_header = MCA_Utils::get_authorization_header();
        if (!$auth_header) {
            return new WP_Error('mca_missing_authorization', __('Cabeçalho Authorization ausente. Use Authorization: Bearer <TOKEN>.', 'mortgage-calculator-api'), ['status' => 401]);
        }
        $token = MCA_Utils::extract_bearer_from_header($auth_header);
        if (!$token) {
            return new WP_Error('mca_invalid_authorization_format', __('Formato de Authorization inválido. Esperado: Bearer <TOKEN>.', 'mortgage-calculator-api'), ['status' => 401]);
        }
        if (!password_verify($token, $token_hash)) {
            return new WP_Error('mca_invalid_token', __('Token inválido.', 'mortgage-calculator-api'), ['status' => 401]);
        }
        return true;
    }

    /**
     * Permission callback for HMAC-signed token or nonce authentication.
     * 
     * Used for public block endpoints. Accepts both HMAC tokens (X-MCA-SIG header)
     * and legacy WordPress nonces (X-MCA-Nonce header) for backward compatibility.
     * 
     * @param WP_REST_Request $request The REST request object.
     * @return bool|WP_Error True if valid token/nonce, WP_Error otherwise.
     */
    public static function permission_signed_or_nonce(WP_REST_Request $request) {
        // 1) try signed token header
        $token = $request->get_header('x-mca-sig') ?: $request->get_param('mca_token');
        if ($token) {
            $verify = MCA_Utils::verify_signed_token($token, 10 * MINUTE_IN_SECONDS);
            if (is_wp_error($verify)) {
                return $verify;
            }
            // optional endpoint check
            if (!empty($verify['endpoint']) && $verify['endpoint'] !== $request->get_route()) {
                return new WP_Error('mca_endpoint_mismatch', __('Endpoint não corresponde ao token.', 'mortgage-calculator-api'), ['status'=>403]);
            }
            return true;
        }

        // 2) fallback: legacy wp nonce header X-MCA-Nonce
        $nonce = $request->get_header('x-mca-nonce');
        if ($nonce && wp_verify_nonce($nonce, 'mca_public')) {
            return true;
        }

        return new WP_Error('mca_invalid_token_or_nonce', __('Token/Nonce inválido ou ausente.', 'mortgage-calculator-api'), ['status' => 403]);
    }

    /**
     * Handles mortgage calculation requests.
     * 
     * Calculates monthly payment using French amortization method.
     * Returns payment amount, total paid, and total interest.
     * 
     * @param WP_REST_Request $request The REST request object with loan parameters.
     * @return WP_REST_Response|WP_Error Calculation results or validation error.
     */
    public static function handle_calculate(WP_REST_Request $request) {
        $parsed = MCA_Utils::parse_and_validate_input($request);
        if (is_wp_error($parsed)) {
            return MCA_Utils::format_wp_error_response($parsed);
        }

        [$P, $n, $annual_rate, $monthly_rate, $type] = $parsed;

        if ($n <= 0) {
            $err = new WP_Error('mca_invalid_duration', __('A duração total em meses deve ser maior que 0.', 'mortgage-calculator-api'), ['status' => 400]);
            return MCA_Utils::format_wp_error_response($err);
        }

        $M = MCA_Utils::calc_monthly_payment($P, $monthly_rate, $n);
        $monthly_payment = number_format((float) $M, 2, '.', '');

        $response = [
            'monthly_payment'  => $monthly_payment,
            'loan_amount'      => $P,
            'duration_months'  => $n,
            'annual_rate'      => $annual_rate,
            'method'           => 'french_amortization',
            'currency'         => 'EUR',
            'metadata'         => [
                'calculation_date' => gmdate('c'),
                'formula'          => 'M = P * [i(1 + i)^n] / [(1 + i)^n – 1]',
            ],
        ];
        return new WP_REST_Response($response, 200);
    }

    /**
     * Handles amortization schedule requests.
     * 
     * Generates complete payment schedule with month-by-month breakdown
     * of payments, interest, principal, and remaining balance.
     * Supports both JSON and CSV output formats.
     * 
     * @param WP_REST_Request $request The REST request object with loan parameters.
     * @return WP_REST_Response|WP_Error Schedule data or validation error.
     */
    public static function handle_schedule(WP_REST_Request $request) {
        $parsed = MCA_Utils::parse_and_validate_input($request);
        if (is_wp_error($parsed)) {
            return MCA_Utils::format_wp_error_response($parsed);
        }

        [$P, $n, $annual_rate, $monthly_rate, $type] = $parsed;

        if ($n <= 0) {
            $err = new WP_Error('mca_invalid_duration', __('A duração total em meses deve ser maior que 0.', 'mortgage-calculator-api'), ['status' => 400]);
            return MCA_Utils::format_wp_error_response($err);
        }

        $M = MCA_Utils::calc_monthly_payment($P, $monthly_rate, $n);
        $M_2 = number_format((float) $M, 2, '.', '');

        $schedule = [];
        $balance = $P;
        $total_interest = 0.0;
        $total_principal = 0.0;

        for ($m = 1; $m <= $n; $m++) {
            $interest  = ($monthly_rate == 0.0) ? 0.0 : $balance * $monthly_rate;
            $principal = (float) $M - $interest;
            if ($principal > $balance) { $principal = $balance; }
            $new_balance = $balance - $principal;

            if ($m === $n) {
                $principal   = $principal + $new_balance;
                $new_balance = 0.0;
            }

            $total_interest  += $interest;
            $total_principal += $principal;

            $schedule[] = [
                'month'     => $m,
                'payment'   => number_format((float) $M, 2, '.', ''),
                'interest'  => number_format((float) $interest, 2, '.', ''),
                'principal' => number_format((float) $principal, 2, '.', ''),
                'balance'   => number_format((float) $new_balance, 2, '.', ''),
            ];

            $balance = $new_balance;
        }

        $summary = [
            'monthly_payment'  => $M_2,
            'total_interest'   => number_format((float) $total_interest, 2, '.', ''),
            'total_principal'  => number_format((float) $total_principal, 2, '.', ''),
            'total_paid'       => number_format((float) ($total_interest + $total_principal), 2, '.', ''),
            'loan_amount'      => $P,
            'duration_months'  => $n,
            'annual_rate'      => $annual_rate,
            'method'           => 'french_amortization',
            'currency'         => 'EUR',
            'metadata'         => [
                'calculation_date' => gmdate('c'),
                'formula'          => 'M = P * [i(1 + i)^n] / [(1 + i)^n – 1]',
            ],
        ];

        if (MCA_Utils::wants_csv($request)) {
            $fh = fopen('php://temp', 'r+');
            fputcsv($fh, ['month', 'payment', 'interest', 'principal', 'balance']);
            foreach ($schedule as $row) {
                fputcsv($fh, [$row['month'], $row['payment'], $row['interest'], $row['principal'], $row['balance']]);
            }
            rewind($fh);
            $csv = stream_get_contents($fh);
            fclose($fh);

            $filename = sprintf('amortization_%s_%d_meses_%s.csv',
                preg_replace('/[^0-9.]/', '', (string) $P),
                $n,
                gmdate('Ymd_His')
            );

            $response = new WP_REST_Response($csv, 200);
            $response->set_headers([
                'Content-Type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
            return $response;
        }

        return new WP_REST_Response(['summary' => $summary, 'schedule' => $schedule], 200);
    }

    /**
     * Generate OpenAPI 3.0 specification JSON.
     * 
     * Creates comprehensive API documentation including all endpoints,
     * request/response schemas, authentication methods, and examples.
     * 
     * @param WP_REST_Request $request The REST request object.
     * @return WP_REST_Response OpenAPI specification in JSON format.
     */
    public static function openapi_json(WP_REST_Request $request): WP_REST_Response {
        $home = home_url();
        $server_wp  = rtrim($home, '/') . '/wp-json';
        $server_friendly = rtrim($home, '/');

        $schemas = [
            'MortgageCalcRequestFixed' => [
                'type' => 'object',
                'required' => ['loan_amount','type','rate'],
                'properties' => [
                    'loan_amount' => ['type' => 'number', 'minimum' => 0.01, 'description' => 'Montante do empréstimo (P)'],
                    'duration_years' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Prazo em anos'],
                    'duration_months' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Prazo em meses'],
                    'type' => ['type' => 'string', 'enum' => ['fixed']],
                    'rate' => ['type' => 'number', 'minimum' => 0, 'description' => 'TAN fixa, em %'],
                ],
                'oneOf' => [
                    ['required' => ['duration_years']],
                    ['required' => ['duration_months']],
                ],
            ],
            'MortgageCalcRequestVariable' => [
                'type' => 'object',
                'required' => ['loan_amount','type','index_rate','spread'],
                'properties' => [
                    'loan_amount' => ['type' => 'number', 'minimum' => 0.01, 'description' => 'Montante do empréstimo (P)'],
                    'duration_years' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Prazo em anos'],
                    'duration_months' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Prazo em meses'],
                    'type' => ['type' => 'string', 'enum' => ['variable']],
                    'index_rate' => ['type' => 'number', 'description' => 'Indexante (p.ex. Euribor), em %'],
                    'spread' => ['type' => 'number', 'description' => 'Spread do banco, em %'],
                ],
                'oneOf' => [
                    ['required' => ['duration_years']],
                    ['required' => ['duration_months']],
                ],
            ],
            'MortgageCalcRequest' => [
                'oneOf' => [
                    ['$ref' => '#/components/schemas/MortgageCalcRequestFixed'],
                    ['$ref' => '#/components/schemas/MortgageCalcRequestVariable'],
                ],
                'discriminator' => [
                    'propertyName' => 'type',
                    'mapping' => [
                        'fixed'    => '#/components/schemas/MortgageCalcRequestFixed',
                        'variable' => '#/components/schemas/MortgageCalcRequestVariable',
                    ],
                ],
            ],
            'MortgageCalcResponse' => [
                'type' => 'object',
                'required' => ['monthly_payment','loan_amount','duration_months','annual_rate','method','currency','metadata'],
                'properties' => [
                    'monthly_payment' => ['type' => 'string', 'pattern' => '^[0-9]+\\.[0-9]{2}$', 'example' => '843.21'],
                    'loan_amount'     => ['type' => 'number', 'example' => 200000],
                    'duration_months' => ['type' => 'integer', 'example' => 360],
                    'annual_rate'     => ['type' => 'number', 'example' => 3.0],
                    'method'          => ['type' => 'string', 'example' => 'french_amortization'],
                    'currency'        => ['type' => 'string', 'example' => 'EUR'],
                    'metadata'        => [
                        'type' => 'object',
                        'properties' => [
                            'calculation_date' => ['type' => 'string', 'format' => 'date-time', 'example' => gmdate('c')],
                            'formula' => ['type' => 'string', 'example' => 'M = P * [i(1 + i)^n] / [(1 + i)^n – 1]'],
                        ],
                    ],
                ],
            ],
            'MortgageScheduleRow' => [
                'type' => 'object',
                'required' => ['month','payment','interest','principal','balance'],
                'properties' => [
                    'month'     => ['type' => 'integer', 'minimum' => 1, 'example' => 1],
                    'payment'   => ['type' => 'string', 'pattern' => '^[0-9]+\\.[0-9]{2}$', 'example' => '843.21'],
                    'interest'  => ['type' => 'string', 'pattern' => '^[0-9]+\\.[0-9]{2}$', 'example' => '500.00'],
                    'principal' => ['type' => 'string', 'pattern' => '^[0-9]+\\.[0-9]{2}$', 'example' => '343.21'],
                    'balance'   => ['type' => 'string', 'pattern' => '^[0-9]+\\.[0-9]{2}$', 'example' => '199656.79'],
                ],
            ],
            'MortgageScheduleResponse' => [
                'type' => 'object',
                'required' => ['summary','schedule'],
                'properties' => [
                    'summary' => [
                        'type' => 'object',
                        'required' => ['monthly_payment','total_interest','total_principal','total_paid','loan_amount','duration_months','annual_rate','method','currency','metadata'],
                        'properties' => [
                            'monthly_payment' => ['type' => 'string', 'pattern' => '^[0-9]+\\.[0-9]{2}$'],
                            'total_interest'  => ['type' => 'string'],
                            'total_principal' => ['type' => 'string'],
                            'total_paid'      => ['type' => 'string'],
                            'loan_amount'     => ['type' => 'number'],
                            'duration_months' => ['type' => 'integer'],
                            'annual_rate'     => ['type' => 'number'],
                            'method'          => ['type' => 'string'],
                            'currency'        => ['type' => 'string'],
                            'metadata'        => [
                                'type' => 'object',
                                'properties' => [
                                    'calculation_date' => ['type' => 'string', 'format' => 'date-time'],
                                    'formula' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                    'schedule' => [
                        'type'  => 'array',
                        'items' => ['$ref' => '#/components/schemas/MortgageScheduleRow'],
                    ],
                ],
            ],
            'ValidationError' => [
                'type' => 'object',
                'required' => ['code','message','status'],
                'properties' => [
                    'code' => ['type' => 'string', 'example' => 'mca_validation_error'],
                    'message' => ['type' => 'string', 'example' => 'Erros de validação.'],
                    'status' => ['type' => 'integer', 'example' => 400],
                    'errors' => [
                        'type' => 'object',
                        'description' => 'Mapa campo -> mensagem de erro',
                        'additionalProperties' => ['type' => 'string'],
                    ],
                ],
            ],
            'UnauthorizedError' => [
                'type' => 'object',
                'properties' => [
                    'code' => ['type' => 'string'],
                    'message' => ['type' => 'string'],
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'status' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
        ];

        $securitySchemes = [
            'bearerToken' => [
                'type' => 'http',
                'scheme' => 'bearer',
                'bearerFormat' => 'Token',
                'description' => 'Envie Authorization: Bearer <TOKEN> (gerado no admin).',
            ],
            'mcaNonce' => [
                'type' => 'apiKey',
                'in' => 'header',
                'name' => 'X-MCA-Nonce',
                'description' => 'Nonce público (gerado server-side, enviado no HTML do bloco).',
            ],
            'mcaHmac' => [
                'type' => 'apiKey',
                'in' => 'header',
                'name' => 'X-MCA-SIG',
                'description' => 'Token HMAC assinado embutido no bloco (data-mca-token).',
            ],
        ];

        $paths = [
            '/mortgage/v1/calculate' => [
                'post' => [
                    'tags' => ['Mortgage'],
                    'summary' => 'Calcula a prestação mensal (Amortização Francesa)',
                    'security' => [['bearerToken' => []]],
                    'requestBody' => [
                        'required' => true,
                        'content' => [
                            'application/json' => [
                                'schema' => ['$ref' => '#/components/schemas/MortgageCalcRequest'],
                                'examples' => [
                                    'fixed' => ['value' => ['loan_amount' => 200000,'duration_years' => 30,'rate' => 3.0,'type' => 'fixed']],
                                    'variable' => ['value' => ['loan_amount' => 200000,'duration_months' => 360,'type' => 'variable','index_rate' => 1.0,'spread' => 1.5]],
                                ],
                            ],
                        ],
                    ],
                    'responses' => [
                        '200' => ['description' => 'OK','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/MortgageCalcResponse']]]],
                        '400' => ['description' => 'Erro de validação','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ValidationError']]]],
                        '401' => ['description' => 'Não autorizado','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/UnauthorizedError']]]],
                    ],
                ],
            ],
            '/mortgage/v1/schedule' => [
                'post' => [
                    'tags' => ['Mortgage'],
                    'summary' => 'Gera a tabela de amortização (mês a mês)',
                    'security' => [['bearerToken' => []]],
                    'parameters' => [[ 'in' => 'query', 'name' => 'format', 'schema' => ['type' => 'string','enum' => ['json','csv']], 'required' => false, 'description' => 'json (padrão) ou csv' ]],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/MortgageCalcRequest']]]],
                    'responses' => [
                        '200' => ['description' => 'OK','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/MortgageScheduleResponse']],'text/csv' => ['schema' => ['type' => 'string']]]],
                        '400' => ['description' => 'Erro de validação','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ValidationError']]]],
                        '401' => ['description' => 'Não autorizado','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/UnauthorizedError']]]],
                    ],
                ],
            ],
            '/mortgage/v1/block-calculate' => [
                'post' => [
                    'tags' => ['Block'],
                    'summary' => 'Cálculo (uso via bloco, protegido por token HMAC ou nonce)',
                    'security' => [['mcaHmac' => []], ['mcaNonce' => []]],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/MortgageCalcRequest']]]],
                    'responses' => [
                        '200' => ['description' => 'OK','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/MortgageCalcResponse']]]],
                        '400' => ['description' => 'Erro de validação','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ValidationError']]]],
                        '403' => ['description' => 'Token/Nonce inválido ou ausente'],
                    ],
                ],
            ],
            '/mortgage/v1/block-schedule' => [
                'post' => [
                    'tags' => ['Block'],
                    'summary' => 'Tabela de amortização (uso via bloco, protegido por token HMAC ou nonce)',
                    'security' => [['mcaHmac' => []], ['mcaNonce' => []]],
                    'parameters' => [[ 'in' => 'query', 'name' => 'format', 'schema' => ['type' => 'string','enum' => ['json','csv']], 'required' => false, 'description' => 'json (padrão) ou csv' ]],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/MortgageCalcRequest']]]],
                    'responses' => [
                        '200' => ['description' => 'OK','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/MortgageScheduleResponse']],'text/csv' => ['schema' => ['type' => 'string']]]],
                        '400' => ['description' => 'Erro de validação','content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ValidationError']]]],
                        '403' => ['description' => 'Token/Nonce inválido ou ausente'],
                    ],
                ],
            ],
        ];

        $doc = [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'Mortgage Calculator API',
                'version' => MCA_VERSION,
                'description' => "API para cálculo de prestação e tabela de amortização (método Francês).\n\nAutenticação:\n- Bearer Token (endpoints privados) — gere no admin.\n- X-MCA-SIG (token HMAC) ou X-MCA-Nonce (fallback) para endpoints do bloco.",
            ],
            'servers' => [
                ['url' => $server_wp, 'description' => 'WordPress REST'],
                ['url' => $server_friendly, 'description' => 'Friendly paths (/api/...)'],
            ],
            'tags' => [
                ['name' => 'Mortgage', 'description' => 'APIs para uso externo (Bearer)'],
                ['name' => 'Block', 'description' => 'APIs para uso do bloco (token HMAC/nonce)'],
            ],
            'paths' => $paths,
            'components' => [
                'schemas' => $schemas,
                'securitySchemes' => $securitySchemes,
            ],
        ];

        $response = new WP_REST_Response($doc, 200);
        $response->set_headers(['Content-Type' => 'application/json; charset=UTF-8']);
        return $response;
    }
}