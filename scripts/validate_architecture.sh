#!/bin/bash
# Validation Script - Verify new architecture is complete and working

set -e

PROJECT_ROOT="/Applications/MAMP/htdocs/POSSystemKalli"
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

echo "==============================================="
echo "POSSystemKalli Architecture Validation"
echo "==============================================="
echo ""

# Counter
TOTAL=0
PASSED=0

# Function to check file existence
check_file() {
    local file=$1
    local name=$2
    TOTAL=$((TOTAL+1))
    
    if [ -f "$file" ]; then
        echo -e "${GREEN}✓${NC} $name"
        PASSED=$((PASSED+1))
    else
        echo -e "${RED}✗${NC} $name - NOT FOUND: $file"
    fi
}

# Function to check directory existence
check_dir() {
    local dir=$1
    local name=$2
    TOTAL=$((TOTAL+1))
    
    if [ -d "$dir" ]; then
        echo -e "${GREEN}✓${NC} $name"
        PASSED=$((PASSED+1))
    else
        echo -e "${RED}✗${NC} $name - NOT FOUND: $dir"
    fi
}

# Function to check for syntax errors in PHP
check_php_syntax() {
    local file=$1
    local name=$2
    TOTAL=$((TOTAL+1))
    
    if php -l "$file" > /dev/null 2>&1; then
        echo -e "${GREEN}✓${NC} $name (syntax OK)"
        PASSED=$((PASSED+1))
    else
        echo -e "${RED}✗${NC} $name - SYNTAX ERROR"
        php -l "$file"
    fi
}

echo "1. Checking Controllers..."
CONTROLLERS=(
    "BaseController.php"
    "OrderController.php"
    "TableController.php"
    "ProductController.php"
    "KitchenController.php"
    "BarController.php"
    "BreakfastController.php"
    "PrinterController.php"
    "PromotionController.php"
    "ReportController.php"
    "UserController.php"
    "SettingsController.php"
    "AuthController.php"
)

for controller in "${CONTROLLERS[@]}"; do
    check_file "$PROJECT_ROOT/src/Controllers/$controller" "Controller: $controller"
done

echo ""
echo "2. Checking Models..."
MODELS=(
    "Order.php"
    "Table.php"
    "Product.php"
    "User.php"
)

for model in "${MODELS[@]}"; do
    check_file "$PROJECT_ROOT/src/Models/$model" "Model: $model"
done

echo ""
echo "3. Checking Services..."
SERVICES=(
    "OrderService.php"
    "TableService.php"
    "ProductService.php"
)

for service in "${SERVICES[@]}"; do
    check_file "$PROJECT_ROOT/src/Services/$service" "Service: $service"
done

echo ""
echo "4. Checking API Router..."
check_file "$PROJECT_ROOT/api/index.php" "API: index.php (versioning)"
check_file "$PROJECT_ROOT/api/v1.php" "API: v1.php (router)"

echo ""
echo "5. Checking Documentation..."
check_file "$PROJECT_ROOT/docs/ARQUITECTURA.md" "Docs: ARQUITECTURA.md"
check_file "$PROJECT_ROOT/docs/API_ENDPOINTS.md" "Docs: API_ENDPOINTS.md"
check_file "$PROJECT_ROOT/docs/STATUS.md" "Docs: STATUS.md"
check_file "$PROJECT_ROOT/docs/TESTING.md" "Docs: TESTING.md"
check_file "$PROJECT_ROOT/docs/CONSOLIDACION_ARCHIVOS.md" "Docs: CONSOLIDACION_ARCHIVOS.md"

echo ""
echo "6. Checking Configuration..."
check_file "$PROJECT_ROOT/.env.example" "Config: .env.example"
check_file "$PROJECT_ROOT/config.php" "Config: config.php"

echo ""
echo "7. Checking Testing Framework..."
check_file "$PROJECT_ROOT/phpunit.xml" "Testing: phpunit.xml"
check_file "$PROJECT_ROOT/tests/TestCase.php" "Testing: TestCase.php"
check_file "$PROJECT_ROOT/tests/bootstrap.php" "Testing: bootstrap.php"
check_dir "$PROJECT_ROOT/tests/Unit/Controllers" "Testing: Controllers test directory"

echo ""
echo "8. Checking Migration Scripts..."
check_file "$PROJECT_ROOT/scripts/migrate_legacy_files.sh" "Scripts: migrate_legacy_files.sh"
check_file "$PROJECT_ROOT/scripts/audit_consolidation_status.sh" "Scripts: audit_consolidation_status.sh"

echo ""
echo "9. Checking PHP Syntax..."
echo "   (Spot checking controllers)"
check_php_syntax "$PROJECT_ROOT/src/Controllers/BaseController.php" "BaseController syntax"
check_php_syntax "$PROJECT_ROOT/src/Controllers/OrderController.php" "OrderController syntax"
check_php_syntax "$PROJECT_ROOT/src/Controllers/ProductController.php" "ProductController syntax"

echo ""
echo "10. Checking API Router..."
if grep -q "ProductController" "$PROJECT_ROOT/api/v1.php"; then
    echo -e "${GREEN}✓${NC} Router has ProductController mapping"
    PASSED=$((PASSED+1))
else
    echo -e "${RED}✗${NC} Router missing ProductController mapping"
fi
TOTAL=$((TOTAL+1))

if grep -q "KitchenController" "$PROJECT_ROOT/api/v1.php"; then
    echo -e "${GREEN}✓${NC} Router has KitchenController mapping"
    PASSED=$((PASSED+1))
else
    echo -e "${RED}✗${NC} Router missing KitchenController mapping"
fi
TOTAL=$((TOTAL+1))

echo ""
echo "==============================================="
echo "Summary: $PASSED / $TOTAL checks passed"
echo "==============================================="

if [ $PASSED -eq $TOTAL ]; then
    echo -e "${GREEN}✓ All validations passed!${NC}"
    echo ""
    echo "Next steps:"
    echo "1. Test API endpoints with Postman/curl"
    echo "2. Run composer test to verify tests"
    echo "3. Migrate legacy files: bash scripts/migrate_legacy_files.sh"
    echo "4. Monitor application for 30 days"
    echo "5. Remove deprecated/ directory"
    exit 0
else
    echo -e "${RED}✗ Some validations failed. Please review above.${NC}"
    exit 1
fi
