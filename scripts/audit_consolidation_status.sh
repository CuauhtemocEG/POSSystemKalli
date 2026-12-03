#!/bin/bash
# Script para auditar y visualizar estado de consolidación
# Ubicación: scripts/audit_consolidation_status.sh

PROJECT_ROOT="/Applications/MAMP/htdocs/POSSystemKalli"

echo "════════════════════════════════════════════════════════════════"
echo "AUDITORÍA DE CONSOLIDACIÓN - POSSystemKalli"
echo "════════════════════════════════════════════════════════════════"
echo ""

# Colores
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}1. ESTADO ACTUAL DE CONTROLLERS${NC}"
echo "───────────────────────────────────────────────────────────────"

echo -e "${GREEN}✅ Controllers Creados (en /src/Controllers/):${NC}"
ls -1 $PROJECT_ROOT/src/Controllers/*.php | xargs -I {} basename {} | sed 's/^/   ✓ /'

echo ""
echo -e "${RED}❌ Controllers Faltantes (TODO):${NC}"
echo "   ⏳ ProductController.php"
echo "   ⏳ KitchenController.php"
echo "   ⏳ BarController.php"
echo "   ⏳ BreakfastController.php"
echo "   ⏳ PrinterController.php"
echo "   ⏳ PromotionController.php"
echo "   ⏳ ReportController.php"
echo "   ⏳ UserController.php"
echo "   ⏳ SettingsController.php"
echo "   ⏳ AuthController.php"

echo ""
echo -e "${BLUE}2. ARCHIVOS LEGACY A CONSOLIDAR${NC}"
echo "───────────────────────────────────────────────────────────────"

echo -e "${YELLOW}📁 /controllers ($(find $PROJECT_ROOT/controllers -name "*.php" | wc -l) archivos):${NC}"
find $PROJECT_ROOT/controllers -maxdepth 1 -name "*.php" -type f | wc -l | sed 's/^/   Total: /'

echo ""
echo -e "${YELLOW}📁 /api (Legacy):${NC}"
find $PROJECT_ROOT/api -name "*.php" -type f | grep -v "index.php\|v1.php" | wc -l | sed 's/^/   Total: /'

echo ""
echo -e "${BLUE}3. ESTADO DE TESTS${NC}"
echo "───────────────────────────────────────────────────────────────"

if [ -f "$PROJECT_ROOT/phpunit.xml" ]; then
    echo -e "${GREEN}✓ phpunit.xml${NC} configurado"
else
    echo -e "${RED}✗ phpunit.xml${NC} NO existe"
fi

if [ -d "$PROJECT_ROOT/tests" ]; then
    TEST_COUNT=$(find $PROJECT_ROOT/tests -name "*Test.php" | wc -l)
    echo -e "${GREEN}✓ Tests creados: $TEST_COUNT${NC}"
else
    echo -e "${RED}✗ Directorio tests${NC} NO existe"
fi

echo ""
echo -e "${BLUE}4. DOCUMENTACIÓN${NC}"
echo "───────────────────────────────────────────────────────────────"

DOCS_REQUIRED=(
    "ARQUITECTURA.md"
    "API_ENDPOINTS.md"
    "REORGANIZACION_ESCALABLE.md"
    "CONSOLIDACION_ARCHIVOS.md"
    "TESTING.md"
)

for doc in "${DOCS_REQUIRED[@]}"; do
    if [ -f "$PROJECT_ROOT/docs/$doc" ]; then
        echo -e "${GREEN}✓ $doc${NC}"
    else
        echo -e "${RED}✗ $doc${NC}"
    fi
done

echo ""
echo -e "${BLUE}5. ESTADÍSTICAS${NC}"
echo "───────────────────────────────────────────────────────────────"

TOTAL_CONTROLLERS=$(find $PROJECT_ROOT/controllers -name "*.php" -type f | wc -l)
TOTAL_API=$(find $PROJECT_ROOT/api -name "*.php" -type f | wc -l)
TOTAL_SRC=$(find $PROJECT_ROOT/src/Controllers -name "*.php" -type f | wc -l)

echo "Total archivos en /controllers: $TOTAL_CONTROLLERS"
echo "Total archivos en /api: $TOTAL_API"
echo "Total Controllers en /src/Controllers: $TOTAL_SRC"
echo "---"
echo "Archivos a consolidar: $((TOTAL_CONTROLLERS + TOTAL_API - 2))"
echo "Consolidados: $TOTAL_SRC"

PERCENTAGE=$((TOTAL_SRC * 100 / 11))
echo ""
echo -e "Progreso de consolidación: ${YELLOW}$PERCENTAGE%${NC}"

echo ""
echo -e "${BLUE}6. PRÓXIMOS PASOS${NC}"
echo "───────────────────────────────────────────────────────────────"
echo "1. Crear ProductController (consolidar CRUD de productos)"
echo "2. Crear KitchenController (consolidar comandas de cocina)"
echo "3. Crear BarController (consolidar comandas de bar)"
echo "4. Crear BreakfastController (consolidar comandas de desayunos)"
echo "5. Crear tests para cada controller"
echo "6. Validar con: composer test"
echo "7. Mover legacy a /deprecated/ cuando validado"
echo "8. Eliminar después de 30 días sin tráfico"

echo ""
echo "════════════════════════════════════════════════════════════════"
echo "Para más información, ver:"
echo "  - docs/REORGANIZACION_ESCALABLE.md"
echo "  - docs/CONSOLIDACION_ARCHIVOS.md"
echo "  - docs/TESTING.md"
echo "════════════════════════════════════════════════════════════════"
