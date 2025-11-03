<?php
// Bootstrap de testes para o plugin Mortgage Calculator API
// Este arquivo garante que um stub mÃ­nimo de WP_UnitTestCase exista
// imediatamente (para evitar fatais em tempo de compilaÃ§Ã£o quando o PHPUnit
// carrega/parsa arquivos de teste), e depois carrega o autoload do Composer.

// --- DefiniÃ§Ã£o de DEFAULT_API_URL (se ainda nÃ£o estiver definida) ---
if (!defined('DEFAULT_API_URL')) {
    // Ajustado para apontar ao WordPress que estÃ¡ em /api no seu WAMP
    define('DEFAULT_API_URL', 'http://localhost/api');
}

// --- Stub mÃ­nimo imediato (evita fatal quando phpunit faz parsing antes do bootstrap) ---
if (!class_exists('WP_UnitTestCase', false)) {
    class WP_UnitTestCase {}
}

// --- Carrega autoload do Composer (se existir) ---
$autoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
} else {
    fwrite(STDERR, "Composer autoload not found: {$autoload}\n");
}

// --- DefiniÃ§Ãµes essenciais (evitar guardas nos includes que usam ABSPATH) ---
if (!defined('ABSPATH')) {
    define('ABSPATH', realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR);
}
if (!defined('MCA_PLUGIN_DIR')) {
    define('MCA_PLUGIN_DIR', realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR);
}
if (!defined('MCA_VERSION')) {
    define('MCA_VERSION', '0.0.0');
}

// --- Incluir todos os arquivos do diretÃ³rio includes/ (se houver) ---
$includes_dir = __DIR__ . '/../includes';
if (is_dir($includes_dir)) {
    foreach (glob($includes_dir . '/*.php') as $file) {
        require_once $file;
    }
}

// --- Stubs mÃ­nimos do WordPress (adicionar o que for necessÃ¡rio nos testes) ---

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request {
        protected $params = [];
        protected $body_params = [];

        public function __construct($method = null, $route = null) {}
        public function set_body_params(array $params) { $this->body_params = $params; }
        public function get_param($name, $default = null) {
            if (array_key_exists($name, $this->body_params)) {
                return $this->body_params[$name];
            }
            return $this->params[$name] ?? $default;
        }
        public function get_json_params() { return $this->body_params; }
    }
}

if (!class_exists('WP_Error')) {
    class WP_Error {
        protected $errors = [];
        protected $error_data = [];

        public function __construct($code = '', $message = '', $data = null) {
            if ($code !== '') {
                $this->errors[$code][] = $message;
                $this->error_data[$code] = $data;
            }
        }

        public function get_error_code() {
            return empty($this->errors) ? '' : array_key_first($this->errors);
        }

        public function get_error_message($code = null) {
            if ($code === null) {
                $code = $this->get_error_code();
            }
            if ($code === '' || !isset($this->errors[$code])) {
                return '';
            }
            return implode("\n", $this->errors[$code]);
        }

        public function get_error_data($code = null) {
            if ($code === null) {
                $code = $this->get_error_code();
            }
            return $this->error_data[$code] ?? null;
        }

        public function has_errors() {
            return !empty($this->errors);
        }
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing) {
        return $thing instanceof WP_Error;
    }
}

if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response {
        protected $data;
        protected $status = 200;

        public function __construct($data = null, $status = 200) {
            $this->data = $data;
            $this->status = $status;
        }

        public function get_data() { return $this->data; }
        public function get_status() { return $this->status; }
    }
}

// --- OpÃ§Ãµes simples em memÃ³ria para os testes ---
if (!function_exists('update_option')) {
    function update_option($option, $value) {
        static $opts = [];
        $opts[$option] = $value;
        return true;
    }
}

if (!function_exists('get_option')) {
    function get_option($option, $default = false) {
        static $opts = [];
        return $opts[$option] ?? $default;
    }
}

// --- FunÃ§Ãµes auxiliares simples (adicionar mais conforme os testes precisarem) ---

if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data) {
        return json_encode($data);
    }
}

// --- Fim do bootstrap ---

