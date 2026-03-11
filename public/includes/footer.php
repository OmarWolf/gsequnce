<?php
/**
 * SSD Enterprise Footer Component
 * Version: 2.1.0
 */

if (!defined('SSD_ACCESS')) {
    define('SSD_ACCESS', true);
}

// Page load time
$pageLoadTime = defined('SCRIPT_START') ? round(microtime(true) - SCRIPT_START, 3) : 0;

// Asset version
$assetVersion = defined('ASSET_VERSION') ? ASSET_VERSION : '2.1.0';
?>
    </div> <!-- Close pageContent -->
    
    <!-- Floating Action Button for mobile -->
    <button id="fabButton" 
            class="fixed bottom-6 right-6 bg-blue-600 text-white p-4 rounded-full shadow-lg hover:bg-blue-700 transition-all hover:scale-110 focus:outline-none focus:ring-2 focus:ring-blue-500 md:hidden z-50"
            aria-label="Quick actions">
        <i class="fas fa-plus" aria-hidden="true"></i>
    </button>
    
    <!-- Toast Notification Container -->
    <div id="toast-container" class="fixed top-4 right-4 z-50 space-y-2"></div>
    
    <!-- Global Loading Overlay -->
    <div id="globalLoadingOverlay" 
         class="fixed inset-0 bg-gray-900/50 flex items-center justify-center z-[100] hidden"
         role="alert"
         aria-live="assertive">
        <div class="bg-white rounded-lg p-8 flex flex-col items-center shadow-2xl">
            <div class="loading-spinner mb-4" aria-label="Loading"></div>
            <p class="text-gray-700" id="loadingMessage">Loading...</p>
        </div>
    </div>
</main> <!-- Close mainContent -->

<!-- Global JavaScript -->
<script>
// Application configuration
const APP_CONFIG = {
    debug: <?= defined('DEBUG_MODE') && DEBUG_MODE ? 'true' : 'false' ?>,
    version: '<?= $assetVersion ?>',
    csrfToken: '<?= $_SESSION['csrf_token'] ?? '' ?>',
    userId: '<?= $userId ?? '' ?>',
    baseUrl: '<?= defined('BASE_URL') ? BASE_URL : '' ?>'
};

// Utility Functions
const AppUtils = {
    debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    },

    formatDate(date, format = 'full') {
        const d = new Date(date);
        const options = format === 'full' 
            ? { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' }
            : { year: 'numeric', month: 'short', day: 'numeric' };
        return d.toLocaleDateString('fr-FR', options);
    },

    sanitizeHTML(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    },

    generateId() {
        return Date.now().toString(36) + Math.random().toString(36).substr(2);
    }
};

// Sidebar Manager
const SidebarManager = {
    init() {
        this.sidebar = document.getElementById('sidebar');
        this.mainContent = document.getElementById('mainContent');
        this.toggleBtn = document.getElementById('sidebarToggle');
        this.toggleIcon = this.toggleBtn?.querySelector('i');
        
        this.loadState();
        this.attachEvents();
        this.handleResponsive();
        
        window.addEventListener('resize', AppUtils.debounce(() => this.handleResponsive(), 250));
    },

    loadState() {
        const collapsed = localStorage.getItem('sidebarCollapsed') === 'true';
        if (collapsed) {
            this.collapse();
        } else {
            this.expand();
        }
    },

    collapse() {
        this.sidebar?.classList.add('collapsed');
        this.mainContent?.classList.remove('ml-64');
        this.mainContent?.classList.add('ml-20');
        if (this.toggleIcon) {
            this.toggleIcon.classList.remove('fa-chevron-left');
            this.toggleIcon.classList.add('fa-chevron-right');
        }
        this.toggleBtn?.setAttribute('aria-expanded', 'false');
        localStorage.setItem('sidebarCollapsed', 'true');
    },

    expand() {
        this.sidebar?.classList.remove('collapsed');
        this.mainContent?.classList.add('ml-64');
        this.mainContent?.classList.remove('ml-20');
        if (this.toggleIcon) {
            this.toggleIcon.classList.add('fa-chevron-left');
            this.toggleIcon.classList.remove('fa-chevron-right');
        }
        this.toggleBtn?.setAttribute('aria-expanded', 'true');
        localStorage.setItem('sidebarCollapsed', 'false');
    },

    toggle() {
        if (this.sidebar?.classList.contains('collapsed')) {
            this.expand();
        } else {
            this.collapse();
        }
    },

    attachEvents() {
        this.toggleBtn?.addEventListener('click', () => this.toggle());
        
        // Keyboard shortcut: Alt + S to toggle sidebar
        document.addEventListener('keydown', (e) => {
            if (e.altKey && e.key === 's') {
                e.preventDefault();
                this.toggle();
            }
        });
    },

    handleResponsive() {
        if (window.innerWidth < 768) {
            this.collapse();
            this.toggleBtn?.classList.add('hidden');
        } else {
            this.toggleBtn?.classList.remove('hidden');
        }
    }
};

// Dark Mode Manager
const DarkModeManager = {
    init() {
        this.toggleBtn = document.getElementById('darkModeToggle');
        this.icon = this.toggleBtn?.querySelector('i');
        this.prefersDark = window.matchMedia('(prefers-color-scheme: dark)');
        
        this.loadPreference();
        this.attachEvents();
        
        this.prefersDark.addEventListener('change', (e) => {
            if (!localStorage.getItem('darkMode')) {
                this.setTheme(e.matches);
            }
        });
    },

    loadPreference() {
        const saved = localStorage.getItem('darkMode');
        if (saved === 'true') {
            this.enable();
        } else if (saved === 'false') {
            this.disable();
        } else {
            this.setTheme(this.prefersDark.matches);
        }
    },

    enable() {
        document.body.classList.add('dark');
        this.icon?.classList.remove('fa-moon');
        this.icon?.classList.add('fa-sun');
        localStorage.setItem('darkMode', 'true');
    },

    disable() {
        document.body.classList.remove('dark');
        this.icon?.classList.add('fa-moon');
        this.icon?.classList.remove('fa-sun');
        localStorage.setItem('darkMode', 'false');
    },

    setTheme(isDark) {
        if (isDark) {
            document.body.classList.add('dark');
            this.icon?.classList.remove('fa-moon');
            this.icon?.classList.add('fa-sun');
        } else {
            document.body.classList.remove('dark');
            this.icon?.classList.add('fa-moon');
            this.icon?.classList.remove('fa-sun');
        }
    },

    toggle() {
        if (document.body.classList.contains('dark')) {
            this.disable();
        } else {
            this.enable();
        }
    },

    attachEvents() {
        this.toggleBtn?.addEventListener('click', () => this.toggle());
        
        document.addEventListener('keydown', (e) => {
            if (e.altKey && e.key === 'd') {
                e.preventDefault();
                this.toggle();
            }
        });
    }
};

// Notification System
const NotificationSystem = {
    container: document.getElementById('toast-container'),

    show(message, type = 'info', duration = 5000) {
        if (!this.container) {
            this.createContainer();
        }

        const id = AppUtils.generateId();
        const icons = {
            success: 'fa-check-circle',
            error: 'fa-times-circle',
            warning: 'fa-exclamation-triangle',
            info: 'fa-info-circle'
        };
        
        const colors = {
            success: 'border-green-500 bg-green-50',
            error: 'border-red-500 bg-red-50',
            warning: 'border-yellow-500 bg-yellow-50',
            info: 'border-blue-500 bg-blue-50'
        };

        const textColors = {
            success: 'text-green-800',
            error: 'text-red-800',
            warning: 'text-yellow-800',
            info: 'text-blue-800'
        };

        const toast = document.createElement('div');
        toast.id = `toast-${id}`;
        toast.className = `transform transition-all duration-300 translate-x-0 opacity-100 ${colors[type]} border-l-4 p-4 rounded-lg shadow-lg max-w-md mb-2`;
        toast.setAttribute('role', 'alert');
        
        toast.innerHTML = `
            <div class="flex items-start">
                <div class="flex-shrink-0">
                    <i class="fas ${icons[type]} ${textColors[type]}" aria-hidden="true"></i>
                </div>
                <div class="ml-3 flex-1">
                    <p class="text-sm font-medium capitalize ${textColors[type]}">${type}</p>
                    <p class="mt-1 text-sm ${textColors[type].replace('800', '600')}">${AppUtils.sanitizeHTML(message)}</p>
                </div>
                <div class="ml-4 flex-shrink-0 flex">
                    <button onclick="this.closest('[role=alert]').remove()" 
                            class="inline-flex ${textColors[type].replace('800', '400')} hover:${textColors[type]} focus:outline-none"
                            aria-label="Close">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
        `;

        this.container.appendChild(toast);

        if (duration > 0) {
            setTimeout(() => {
                const element = document.getElementById(`toast-${id}`);
                if (element) {
                    element.style.opacity = '0';
                    element.style.transform = 'translateX(100%)';
                    setTimeout(() => element.remove(), 300);
                }
            }, duration);
        }

        return id;
    },

    success(message, duration) {
        return this.show(message, 'success', duration);
    },

    error(message, duration) {
        return this.show(message, 'error', duration);
    },

    warning(message, duration) {
        return this.show(message, 'warning', duration);
    },

    info(message, duration) {
        return this.show(message, 'info', duration);
    },

    createContainer() {
        this.container = document.createElement('div');
        this.container.id = 'toast-container';
        this.container.className = 'fixed top-4 right-4 z-50 space-y-2';
        document.body.appendChild(this.container);
    }
};

// Loading Overlay Manager
const LoadingManager = {
    overlay: document.getElementById('globalLoadingOverlay'),
    messageEl: document.getElementById('loadingMessage'),

    show(message = 'Loading...') {
        if (!this.overlay) {
            this.createOverlay();
        }
        if (this.messageEl) {
            this.messageEl.textContent = message;
        }
        this.overlay.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    },

    hide() {
        if (this.overlay) {
            this.overlay.classList.add('hidden');
            document.body.style.overflow = '';
        }
    },

    createOverlay() {
        this.overlay = document.createElement('div');
        this.overlay.id = 'globalLoadingOverlay';
        this.overlay.className = 'fixed inset-0 bg-gray-900/50 flex items-center justify-center z-[100] hidden';
        this.overlay.setAttribute('role', 'alert');
        this.overlay.setAttribute('aria-live', 'assertive');
        
        this.overlay.innerHTML = `
            <div class="bg-white rounded-lg p-8 flex flex-col items-center shadow-2xl">
                <div class="loading-spinner mb-4" aria-label="Loading"></div>
                <p class="text-gray-700" id="loadingMessage">Loading...</p>
            </div>
        `;
        
        document.body.appendChild(this.overlay);
        this.messageEl = document.getElementById('loadingMessage');
    }
};

// Keyboard Shortcuts
const KeyboardShortcuts = {
    init() {
        document.addEventListener('keydown', (e) => {
            if (e.target.matches('input, textarea, select, [contenteditable]')) {
                return;
            }

            if ((e.ctrlKey || e.metaKey) && e.key === '/') {
                e.preventDefault();
                this.showShortcutsHelp();
            }

            if (e.key === '?' && !e.shiftKey) {
                e.preventDefault();
                this.showShortcutsHelp();
            }

            if (e.key === 'g') {
                this.keyBuffer = 'g';
                setTimeout(() => this.keyBuffer = '', 1000);
            } else if (this.keyBuffer === 'g' && e.key === 'd') {
                window.location.href = 'dashboard.php';
                this.keyBuffer = '';
            }
        });
    },

    keyBuffer: '',

    showShortcutsHelp() {
        const shortcuts = [
            { key: 'Alt + S', description: 'Toggle sidebar' },
            { key: 'Alt + D', description: 'Toggle dark mode' },
            { key: '?', description: 'Show this help' },
            { key: 'g + d', description: 'Go to Dashboard' },
            { key: 'Esc', description: 'Close modals' }
        ];

        let html = '<div class="p-4"><h3 class="font-bold mb-2">Keyboard Shortcuts</h3><ul class="space-y-1">';
        shortcuts.forEach(s => {
            html += `<li class="flex justify-between"><span class="font-mono bg-gray-100 px-2 py-1 rounded">${s.key}</span><span class="text-gray-600">${s.description}</span></li>`;
        });
        html += '</ul></div>';

        const modal = document.createElement('div');
        modal.className = 'fixed inset-0 bg-gray-900/50 flex items-center justify-center z-[200]';
        modal.innerHTML = `
            <div class="bg-white rounded-lg shadow-xl max-w-md w-full mx-4">
                <div class="p-4 border-b flex justify-between items-center">
                    <h2 class="text-lg font-bold">Keyboard Shortcuts</h2>
                    <button onclick="this.closest('.fixed').remove()" class="text-gray-500 hover:text-gray-700">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                ${html}
                <div class="p-4 border-t text-sm text-gray-500">
                    Press Esc to close
                </div>
            </div>
        `;

        document.body.appendChild(modal);

        const closeHandler = (e) => {
            if (e.key === 'Escape') {
                modal.remove();
                document.removeEventListener('keydown', closeHandler);
            }
        };
        document.addEventListener('keydown', closeHandler);
    }
};

// Initialize all managers
document.addEventListener('DOMContentLoaded', function() {
    SidebarManager.init();
    DarkModeManager.init();
    KeyboardShortcuts.init();

    // Make notification system globally available
    window.toast = NotificationSystem;
    window.loading = LoadingManager;

    // Debug info
    if (APP_CONFIG.debug) {
        console.log('SSD Enterprise v' + APP_CONFIG.version, {
            userId: APP_CONFIG.userId,
            sessionId: '<?= session_id() ?>',
            pageLoadTime: <?= $pageLoadTime ?> + 's'
        });
    }
});

// Global error handler
window.addEventListener('error', function(event) {
    console.error('Global error:', event.error);
    if (APP_CONFIG.debug) {
        NotificationSystem.error('An error occurred. Check console for details.');
    }
});

// Handle AJAX errors
window.addEventListener('unhandledrejection', function(event) {
    console.error('Unhandled promise rejection:', event.reason);
    NotificationSystem.error('An error occurred. Please try again.');
});

// Online/Offline detection
window.addEventListener('online', function() {
    NotificationSystem.success('Connection restored');
});

window.addEventListener('offline', function() {
    NotificationSystem.warning('You are offline. Some features may be unavailable.');
});

// Prefetch common pages
if ('requestIdleCallback' in window) {
    requestIdleCallback(() => {
        const pagesToPrefetch = ['dashboard.php', 'notifications.php'];
        pagesToPrefetch.forEach(page => {
            const link = document.createElement('link');
            link.rel = 'prefetch';
            link.href = page;
            document.head.appendChild(link);
        });
    });
}
</script>

<!-- Alpine.js -->
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.13.3/dist/cdn.min.js" 
        integrity="sha384-6JjC9V9DFD8c/8I3f7YqC7MhYlWvQj77E+oHvP2QpW5jC8b3VR4U5jHq3C6k7fY8" 
        crossorigin="anonymous"></script>

<?php
// Debug mode page load time
if (defined('DEBUG_MODE') && DEBUG_MODE && $pageLoadTime > 0) {
    echo "<!-- Page loaded in {$pageLoadTime} seconds -->\n";
}
?>
</body>
</html>

