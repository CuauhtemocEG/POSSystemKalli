#!/bin/bash
# Migration Script - Move legacy files to deprecated folder
# This script consolidates all legacy files after the new controller-based architecture is validated

set -e

PROJECT_ROOT="/Applications/MAMP/htdocs/POSSystemKalli"
DEPRECATED_DIR="$PROJECT_ROOT/deprecated"
BACKUP_DIR="$PROJECT_ROOT/backup_$(date +%Y%m%d_%H%M%S)"

echo "==============================================="
echo "POSSystemKalli Legacy Files Migration"
echo "==============================================="
echo "Project Root: $PROJECT_ROOT"
echo "Deprecated Dir: $DEPRECATED_DIR"
echo "Backup Dir: $BACKUP_DIR"
echo ""

# Create deprecated directory if it doesn't exist
mkdir -p "$DEPRECATED_DIR"/{controllers,api,views,js}

# Create backup
mkdir -p "$BACKUP_DIR"
cp -r "$PROJECT_ROOT"/controllers "$BACKUP_DIR/" 2>/dev/null || true
cp -r "$PROJECT_ROOT"/api "$BACKUP_DIR/" 2>/dev/null || true
echo "✓ Backup created: $BACKUP_DIR"

# Move legacy controller files to deprecated (but keep the new ones!)
echo ""
echo "Moving legacy controller files..."

# List of NEW controllers to KEEP
NEW_CONTROLLERS=("BaseController.php" "OrderController.php" "TableController.php" "ProductController.php" "KitchenController.php" "BarController.php" "BreakfastController.php" "PrinterController.php" "PromotionController.php" "ReportController.php" "UserController.php" "SettingsController.php" "AuthController.php")

CONTROLLERS_DIR="$PROJECT_ROOT/src/Controllers"
if [ -d "$CONTROLLERS_DIR" ]; then
    for file in "$CONTROLLERS_DIR"/*.php; do
        filename=$(basename "$file")
        # Check if file is in NEW_CONTROLLERS array
        if [[ ! " ${NEW_CONTROLLERS[@]} " =~ " ${filename} " ]]; then
            if [ -f "$file" ]; then
                mv "$file" "$DEPRECATED_DIR/controllers/"
                echo "  → Moved: $filename"
            fi
        fi
    done
fi

# Move legacy API files to deprecated (except api/v1.php and api/index.php)
echo ""
echo "Moving legacy API files..."

API_DIR="$PROJECT_ROOT/api"
if [ -d "$API_DIR" ]; then
    for file in "$API_DIR"/*.php; do
        filename=$(basename "$file")
        if [[ "$filename" != "v1.php" && "$filename" != "v2.php" && "$filename" != "index.php" ]]; then
            if [ -f "$file" ]; then
                mv "$file" "$DEPRECATED_DIR/api/"
                echo "  → Moved: $filename"
            fi
        fi
    done
fi

# Move legacy controller directories from /api/
if [ -d "$API_DIR" ]; then
    for dir in "$API_DIR"/*/; do
        dirname=$(basename "$dir")
        if [[ "$dirname" != "v1" && "$dirname" != "v2" ]]; then
            mv "$dir" "$DEPRECATED_DIR/api/$dirname"
            echo "  → Moved directory: $dirname"
        fi
    done
fi

echo ""
echo "✓ Legacy files moved to deprecated/"
echo ""
echo "==============================================="
echo "Next steps:"
echo "1. Test the application thoroughly"
echo "2. Check /api/v1 endpoints for all resources"
echo "3. Verify all views load correctly"
echo "4. After 30 days observation, delete deprecated/"
echo "==============================================="
