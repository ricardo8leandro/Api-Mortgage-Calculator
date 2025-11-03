# Mortgage Calculator API Plugin - AI Coding Instructions

## Architecture Overview

This is a WordPress plugin providing secure REST API endpoints for mortgage calculations using French amortization method. The plugin has dual authentication patterns:

1. **Private API** (`/mortgage/v1/calculate`, `/mortgage/v1/schedule`) - Bearer token authentication for backend integrations
2. **Public Block API** (`/mortgage/v1/block-calculate`, `/mortgage/v1/block-schedule`) - HMAC-signed token authentication for Gutenberg blocks on cached pages

## Key Components & Patterns

### Authentication Architecture (Critical Pattern)
- **Bearer tokens**: Stored as SHA-256 hash in `mca_api_token_hash` option, validated in `MCA_REST::permission_bearer()`
- **HMAC tokens**: Generated with secret from `mca_hmac_secret` option, include timestamp for TTL (10 min default)
- **Dual validation**: Block endpoints accept both HMAC (`X-MCA-SIG`) and legacy nonce (`X-MCA-Nonce`) headers
- **Security utilities**: All in `MCA_Utils` - use `get_authorization_header()`, `extract_bearer_from_header()`, `verify_hmac_signature()`

### File Structure & Responsibilities
- `mortgage-calculator-api.php` - Main plugin file, initialization hooks
- `includes/class-mca-rest.php` - All REST endpoint definitions and handlers
- `includes/class-mca-utils.php` - Security, validation, calculations (248 lines of utilities)
- `includes/class-mca-block.php` - Gutenberg block registration and rendering
- `includes/class-mca-admin.php` - WordPress admin interface for token management
- `includes/class-mca-rewrites.php` - Pretty URLs (`/api/mortgage/*` instead of `/wp-json/mortgage/v1/*`)

### Testing & Development Workflow

**Run Tests:**
```bash
# Unit tests only (Linux/Mac)
./vendor/bin/phpunit --testsuite=unit

# Windows (WAMP/XAMPP with PHP in PATH)
php vendor\phpunit\phpunit\phpunit --testsuite=unit

# Integration tests (requires WordPress environment)
./vendor/bin/phpunit --testsuite=integration

# All tests with coverage
./vendor/bin/phpunit --coverage-html coverage/
```

**Testing Architecture:**
- **Base Test Class**: `tests/Unit/TestCase.php` provides Brain/Monkey setup for WordPress mocking
- **Validation Tests**: `ValidationTest.php` uses dynamic function detection pattern for business rules
- **Test Organization**: Unit tests extend `MCA\Tests\TestCase`, integration tests make real HTTP calls
- **Bootstrap**: `tests/bootstrap.php` defines `DEFAULT_API_URL` as `http://localhost/api`

**Testing Patterns:**
- Use `setUpBeforeClass()` for detecting available validation functions/classes dynamically
- Mark tests incomplete with `markTestIncomplete()` when dependencies aren't available
- Business rule validation uses callable detection pattern for flexible class/function names

### API Response Patterns

**Validation Errors** (standardized across all endpoints):
```json
{
  "code": "mca_validation_error",
  "message": "Erros de validação.",
  "errors": {
    "loan_amount": "Campo obrigatório: loan_amount (number).",
    "rate": "rate deve ser número maior que 0."
  },
  "status": 400
}
```

**Calculation Response Structure:**
- Always include: `monthly_payment`, `total_paid`, `total_interest`, `loan_amount`
- Schedule endpoints add `amortization_schedule` array with payment details

### Critical Integration Points

1. **WordPress Activation/Deactivation**: 
   - `mca_activate()` generates HMAC secret and flushes rewrite rules
   - `uninstall.php` cleans up `mca_api_token_hash` and `mca_hmac_secret` options

2. **Cache Compatibility**: 
   - Gutenberg blocks use HMAC tokens embedded in HTML (`data-mca-token` attribute)
   - Tokens have short TTL (10 min) to balance security vs cache effectiveness

3. **Asset Management**:
   - `MCA_Utils::asset_version()` uses file modification time for cache busting
   - JavaScript localization via `wp_localize_script` provides endpoint URLs

### Development Commands & Debugging

**Composer Setup:**
```bash
composer install --dev  # Install PHPUnit, Brain/Monkey, PHPStan, PHP-CS-Fixer
composer dump-autoload  # Regenerate autoloader
```

**Code Quality Tools:**
```bash
# Run custom quality analysis
c:\wamp64\bin\php\php8.1.31\php.exe quality-check.php

# PHPStan static analysis (when installed via Composer)
vendor/bin/phpstan analyse --level=6

# PHP-CS-Fixer formatting (when installed via Composer) 
vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php
```

**Plugin Development:**
- Always flush rewrite rules after changing `MCA_Rewrites::add_rules()`
- Test Bearer tokens via WordPress admin: Settings > Simulador API Token
- HMAC token debugging: Check `data-mca-token` attribute in block HTML output
- OpenAPI documentation available at `/api/mortgage/docs` (Swagger UI)
- API spec JSON at `/api/mortgage/openapi.json`

**Token Management Workflow:**
- Generate tokens: Admin creates 64-char tokens, stored as SHA-256 hash in `mca_api_token_hash`
- Token display: Plain token shown via transient for 10 minutes only (`mca_api_token_plain_{user_id}`)
- Token cleanup: Use `MCA_Admin::handle_revoke_token()` to delete both hash and transient

### Common Extension Points

**Adding New Endpoints:**
1. Register in `MCA_REST::register_routes()`
2. Add permission callback (`permission_bearer` or `permission_signed_or_nonce`)
3. Follow validation error pattern using `MCA_Utils::build_validation_error()`
4. Update OpenAPI spec in `MCA_REST::openapi_json()` method

**Adding Business Rule Validation:**
1. Extend `ValidationTest.php` with dynamic function detection pattern
2. Use callable detection for flexible class/function naming (`validate_*`, `BusinessRules::validate*`, `MortgageValidator::validate*`)
3. Mark tests incomplete when validation functions aren't available rather than failing

**Modifying Calculations:**
- Core math functions are in `MCA_Utils` (French amortization method)  
- Always validate input parameters using existing patterns
- Return consistent response structures for API compatibility
- Add corresponding unit tests extending `MCA\Tests\TestCase` for WordPress mocking

## Project-Specific Conventions

**Code Quality Standards (Current Score: 43% → Target: 70%+):**
- All files must include security protection (`ABSPATH` or `WP_UNINSTALL_PLUGIN`)
- Use type hints for function parameters: `function calc(float $P, int $n): float`
- Add return type declarations: `function register_query_vars(array $vars): array`
- Always escape output: `esc_html()`, `esc_attr()`, `esc_url()`
- Implement nonce verification for admin actions: `check_admin_referer()`
- Document all public methods with comprehensive DocBlocks
- Recent improvements: Added 14 new DocBlocks across REST, Admin, Block, and Rewrites classes

**Security Patterns:**
- Never store plain tokens - always use `password_hash()` for Bearer tokens
- HMAC tokens use `hash_hmac('sha256')` with timestamp for TTL validation
- Admin token generation uses `random_bytes(32)` with `wp_generate_password()` fallback

**WordPress Integration:**
- Plugin activation hook generates HMAC secret and flushes rewrite rules
- Uninstall cleanup removes `mca_api_token_hash` and `mca_hmac_secret` options
- Admin interface at Settings > Simulador API Token for token management
- Localization ready with `mortgage-calculator-api` text domain