#!/bin/bash

###############################################################################
# WP Audit Tool - Installation Script
# 
# This script helps you install the WP Audit Tool on your WordPress site
# 
# Usage:
#   ./install.sh /path/to/wordpress
#
###############################################################################

set -e  # Exit on error

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Function to print colored messages
print_info() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

print_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

# Check if path is provided
if [ -z "$1" ]; then
    print_error "WordPress path not provided"
    echo "Usage: $0 /path/to/wordpress"
    exit 1
fi

WP_PATH="$1"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Validate WordPress installation
if [ ! -f "$WP_PATH/wp-config.php" ]; then
    print_error "WordPress installation not found at: $WP_PATH"
    exit 1
fi

print_info "WordPress installation found: $WP_PATH"

# Ask installation method
echo ""
echo "Choose installation method:"
echo "  1) MU-Plugin (Recommended - Always active)"
echo "  2) Regular Plugin (Can be activated/deactivated)"
echo ""
read -p "Enter choice [1-2]: " choice

case $choice in
    1)
        # MU-Plugin installation
        print_info "Installing as MU-Plugin..."
        
        MU_DIR="$WP_PATH/wp-content/mu-plugins"
        TOOL_DIR="$MU_DIR/wp-audit-tool"
        
        # Create mu-plugins directory if it doesn't exist
        if [ ! -d "$MU_DIR" ]; then
            print_info "Creating mu-plugins directory..."
            mkdir -p "$MU_DIR"
        fi
        
        # Create tool directory
        if [ -d "$TOOL_DIR" ]; then
            print_warning "Tool directory already exists. Backing up..."
            mv "$TOOL_DIR" "$TOOL_DIR.backup.$(date +%s)"
        fi
        
        mkdir -p "$TOOL_DIR"
        
        # Copy files
        print_info "Copying files..."
        cp -r "$SCRIPT_DIR/includes" "$TOOL_DIR/"
        cp -r "$SCRIPT_DIR/templates" "$TOOL_DIR/" 2>/dev/null || true
        cp "$SCRIPT_DIR/wp-audit-tool.php" "$MU_DIR/"
        
        # Copy documentation
        cp "$SCRIPT_DIR/README.md" "$TOOL_DIR/"
        cp "$SCRIPT_DIR/QUICKSTART.md" "$TOOL_DIR/" 2>/dev/null || true
        
        # Create output directory
        OUTPUT_DIR="$WP_PATH/wp-content/audit-reports"
        if [ ! -d "$OUTPUT_DIR" ]; then
            print_info "Creating output directory..."
            mkdir -p "$OUTPUT_DIR"
            
            # Add .htaccess for security
            cat > "$OUTPUT_DIR/.htaccess" << 'EOF'
# Deny access to audit reports
<Files "*">
    Order allow,deny
    Deny from all
</Files>
EOF
            print_success "Security .htaccess created"
        fi
        
        # Set permissions
        print_info "Setting permissions..."
        chmod 755 "$TOOL_DIR"
        chmod 644 "$MU_DIR/wp-audit-tool.php"
        chmod 755 "$OUTPUT_DIR"
        
        print_success "MU-Plugin installation complete!"
        print_info "Location: $MU_DIR/wp-audit-tool.php"
        ;;
        
    2)
        # Regular plugin installation
        print_info "Installing as regular plugin..."
        
        PLUGIN_DIR="$WP_PATH/wp-content/plugins/wp-audit-tool"
        
        if [ -d "$PLUGIN_DIR" ]; then
            print_warning "Plugin directory already exists. Backing up..."
            mv "$PLUGIN_DIR" "$PLUGIN_DIR.backup.$(date +%s)"
        fi
        
        # Copy entire directory
        print_info "Copying files..."
        cp -r "$SCRIPT_DIR" "$PLUGIN_DIR"
        
        # Remove installation script from plugin directory
        rm -f "$PLUGIN_DIR/install.sh"
        
        # Create output directory
        OUTPUT_DIR="$WP_PATH/wp-content/audit-reports"
        if [ ! -d "$OUTPUT_DIR" ]; then
            mkdir -p "$OUTPUT_DIR"
            cat > "$OUTPUT_DIR/.htaccess" << 'EOF'
<Files "*">
    Order allow,deny
    Deny from all
</Files>
EOF
        fi
        
        # Set permissions
        chmod 755 "$PLUGIN_DIR"
        chmod 755 "$OUTPUT_DIR"
        
        print_success "Regular plugin installation complete!"
        print_info "Location: $PLUGIN_DIR"
        print_warning "Remember to activate the plugin in WordPress admin or via WP-CLI"
        ;;
        
    *)
        print_error "Invalid choice"
        exit 1
        ;;
esac

# Test if WP-CLI is available
if command -v wp &> /dev/null; then
    print_info "WP-CLI detected"
    echo ""
    read -p "Would you like to run a test audit now? [y/N]: " run_audit
    
    if [[ $run_audit =~ ^[Yy]$ ]]; then
        print_info "Running test audit..."
        cd "$WP_PATH"
        wp audit --format=console
    fi
else
    print_warning "WP-CLI not found. Install WP-CLI to run audits via command line."
fi

echo ""
print_success "Installation complete!"
echo ""
echo "Next steps:"
echo "  1. Read the documentation: $TOOL_DIR/README.md"
echo "  2. Run your first audit:"
echo "     cd $WP_PATH"
echo "     wp audit"
echo ""
echo "  3. View reports in: $OUTPUT_DIR"
echo ""
print_info "For quick start guide, see: $TOOL_DIR/QUICKSTART.md"
