<?php
/**
 * Job Platform - Enhanced Dashboard Shortcode
 * Version: 2.0
 * Fixes: Tab visibility, AJAX handling, security, UX improvements
 */

class JobPlatformDashboard {

    private static $instance = null;

    public static function get_instance() {
        if (self::$instance == null) {
            self::$instance = new JobPlatformDashboard();
        }
        return self::$instance;
    }

    private function __construct() {
        add_shortcode('job_dashboard', array($this, 'dashboard_shortcode'));

        // AJAX handlers
        add_action('wp_ajax_jpp_update_user_profile', array($this, 'update_user_profile'));
        add_action('wp_ajax_jpp_get_dashboard_data', array($this, 'get_dashboard_data'));
        add_action('wp_ajax_jpp_get_notifications', array($this, 'get_notifications'));
        add_action('wp_ajax_jpp_delete_job_listing', array($this, 'delete_job_listing'));
        add_action('wp_ajax_jpp_get_job_data', array($this, 'get_job_data'));
        add_action('wp_ajax_jpp_update_job_listing', array($this, 'update_job_listing'));

        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));

        // Create tables if they don't exist
        add_action('init', array($this, 'check_tables'));
    }

    public function check_tables() {
        global $wpdb;

        $jobs_table = $wpdb->prefix . 'job_listings';
        $applications_table = $wpdb->prefix . 'job_applications';

        // Check if tables exist, if not create them
        if($wpdb->get_var("SHOW TABLES LIKE '$jobs_table'") != $jobs_table) {
            $this->create_tables();
        }
    }

    public function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // Jobs table
        $sql1 = "CREATE TABLE {$wpdb->prefix}job_listings (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            listing_type varchar(20) NOT NULL,
            job_title varchar(255) NOT NULL,
            job_category varchar(100),
            company_name varchar(255),
            location varchar(255),
            job_type varchar(100),
            salary_range varchar(100),
            description text,
            requirements text,
            contact_email varchar(100),
            contact_phone varchar(50),
            views int(11) DEFAULT 0,
            likes int(11) DEFAULT 0,
            status varchar(20) DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";

        // Applications table
        $sql2 = "CREATE TABLE {$wpdb->prefix}job_applications (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            job_id mediumint(9) NOT NULL,
            applicant_name varchar(255),
            applicant_email varchar(255),
            applicant_phone varchar(50),
            message text,
            applied_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY job_id (job_id),
            KEY applied_at (applied_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql1);
        dbDelta($sql2);
    }

    public function enqueue_scripts() {
        if (!is_user_logged_in()) {
            return;
        }

        wp_enqueue_script('jquery');
    }

    public function dashboard_shortcode() {
        if (!is_user_logged_in()) {
            return '<div class="jpp-login-required"><p>Please <a href="' . wp_login_url(get_permalink()) . '">log in</a> to access your dashboard.</p></div>';
        }

        // Generate a fresh nonce for this page load
        $ajax_nonce = wp_create_nonce('jpp_dashboard_nonce');
        $current_user = wp_get_current_user();

        ob_start();
        ?>
        <div class="jpp-dashboard">
            <!-- Toast Notification Container -->
            <div id="jppToastContainer" class="jpp-toast-container"></div>

            <!-- Mobile Header -->
            <div class="jpp-mobile-header">
                <button class="jpp-menu-toggle" id="mobileMenuToggle" aria-label="Toggle menu">
                    <span></span>
                    <span></span>
                    <span></span>
                </button>
                <h2>Job Dashboard</h2>
            </div>

            <!-- Mobile Menu Backdrop -->
            <div class="jpp-mobile-backdrop" id="mobileBackdrop"></div>

            <div class="jpp-dashboard-layout">
                <!-- Sidebar -->
                <aside class="jpp-sidebar" id="sidebar">
                    <div class="jpp-sidebar-header">
                        <h3>Job Platform</h3>
                        <button class="jpp-sidebar-close" id="sidebarClose" aria-label="Close menu">&times;</button>
                    </div>
                    <nav class="jpp-sidebar-nav">
                        <button class="jpp-nav-item active" data-tab="profile">
                            <span class="jpp-nav-icon">👤</span>
                            <span class="jpp-nav-text">Profile</span>
                        </button>
                        <button class="jpp-nav-item" data-tab="listings">
                            <span class="jpp-nav-icon">💼</span>
                            <span class="jpp-nav-text">My Listings</span>
                            <span class="jpp-nav-badge" id="listingsCount" style="display: none;">0</span>
                        </button>
                        <button class="jpp-nav-item" data-tab="notifications">
                            <span class="jpp-nav-icon">🔔</span>
                            <span class="jpp-nav-text">Notifications</span>
                            <span class="jpp-nav-badge" id="notificationsCount" style="display: none;">0</span>
                        </button>
                    </nav>
                    <div class="jpp-sidebar-footer">
                        <a href="<?php echo esc_url(home_url('/list-now/')); ?>" class="jpp-btn jpp-btn-primary jpp-btn-full">+ New Listing</a>
                    </div>
                </aside>

                <!-- Main Content -->
                <main class="jpp-main-content">
                    <!-- Profile Tab -->
                    <div class="jpp-tab-content active" id="profileTab">
                        <div class="jpp-content-header">
                            <h1>Profile Settings</h1>
                            <p>Manage your account information</p>
                        </div>
                        <div class="jpp-card">
                            <form id="profileForm" class="jpp-form">
                                <div class="jpp-form-grid">
                                    <div class="jpp-form-group">
                                        <label for="displayName">Full Name *</label>
                                        <input type="text" id="displayName" name="display_name"
                                               value="<?php echo esc_attr($current_user->display_name); ?>"
                                               required>
                                    </div>
                                    <div class="jpp-form-group">
                                        <label for="userEmail">Email Address *</label>
                                        <input type="email" id="userEmail" name="user_email"
                                               value="<?php echo esc_attr($current_user->user_email); ?>"
                                               required>
                                    </div>
                                </div>
                                <div class="jpp-form-actions">
                                    <button type="submit" class="jpp-btn jpp-btn-primary" id="saveProfileBtn">
                                        <span class="btn-text">Save Changes</span>
                                        <span class="btn-loader" style="display: none;">Saving...</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Listings Tab -->
                    <div class="jpp-tab-content" id="listingsTab">
                        <div class="jpp-content-header">
                            <h1>My Job Listings</h1>
                            <p>Manage your job postings</p>
                        </div>
                        <div class="jpp-card">
                            <div id="listingsTableContainer">
                                <div class="jpp-loading">
                                    <div class="jpp-spinner"></div>
                                    <p>Loading your listings...</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Notifications Tab -->
                    <div class="jpp-tab-content" id="notificationsTab">
                        <div class="jpp-content-header">
                            <h1>Notifications</h1>
                            <p>Job applications for your listings</p>
                        </div>
                        <div class="jpp-card">
                            <div id="notificationsContainer">
                                <div class="jpp-loading">
                                    <div class="jpp-spinner"></div>
                                    <p>Loading notifications...</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </main>
            </div>
        </div>

        <!-- Edit Job Modal -->
        <div class="jpp-modal" id="editJobModal">
            <div class="jpp-modal-backdrop"></div>
            <div class="jpp-modal-dialog">
                <div class="jpp-modal-header">
                    <h3>Edit Job Listing</h3>
                    <button class="jpp-modal-close" aria-label="Close modal">&times;</button>
                </div>
                <div class="jpp-modal-body">
                    <form id="editJobForm" class="jpp-form">
                        <input type="hidden" name="job_id" id="editJobId">
                        <div class="jpp-form-group">
                            <label>Job Title *</label>
                            <input type="text" name="job_title" id="editJobTitle" required>
                        </div>
                        <div class="jpp-form-group">
                            <label>Job Category</label>
                            <select name="job_category" id="editJobCategory">
                                <option value="">Select category</option>
                                <option value="IT & Software">IT & Software</option>
                                <option value="Design & Creative">Design & Creative</option>
                                <option value="Sales & Marketing">Sales & Marketing</option>
                                <option value="Writing & Translation">Writing & Translation</option>
                                <option value="Admin & Support">Admin & Support</option>
                                <option value="Finance & Accounting">Finance & Accounting</option>
                                <option value="Engineering & Architecture">Engineering & Architecture</option>
                                <option value="Legal">Legal</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="jpp-form-group">
                            <label>Company Name</label>
                            <input type="text" name="company_name" id="editCompanyName">
                        </div>
                        <div class="jpp-form-group">
                            <label>Location</label>
                            <input type="text" name="location" id="editLocation" placeholder="e.g. New York, Remote">
                        </div>
                        <div class="jpp-form-grid">
                            <div class="jpp-form-group">
                                <label>Job Type</label>
                                <select name="job_type" id="editJobType">
                                    <option value="">Select type</option>
                                    <option value="full-time">Full-time</option>
                                    <option value="part-time">Part-time</option>
                                    <option value="contract">Contract</option>
                                    <option value="freelance">Freelance</option>
                                    <option value="remote">Remote</option>
                                </select>
                            </div>
                            <div class="jpp-form-group">
                                <label>Salary Range</label>
                                <input type="text" name="salary_range" id="editSalaryRange" placeholder="e.g. $50k - $80k">
                            </div>
                        </div>
                        <div class="jpp-form-group">
                            <label>Description *</label>
                            <textarea name="description" id="editDescription" rows="5" required placeholder="Describe the job role, responsibilities, and requirements..."></textarea>
                        </div>
                    </form>
                </div>
                <div class="jpp-modal-footer">
                    <button type="button" class="jpp-btn jpp-btn-secondary jpp-modal-close">Cancel</button>
                    <button type="button" class="jpp-btn jpp-btn-primary" id="updateJobBtn">
                        <span class="btn-text">Update Listing</span>
                        <span class="btn-loader" style="display: none;">Updating...</span>
                    </button>
                </div>
            </div>
        </div>

        <style>
        /* Base Styles */
        .jpp-dashboard {
            min-height: 100vh;
            background: #f8f9fa;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
        }

        /* Toast Notifications */
        .jpp-toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 10000;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .jpp-toast {
            background: #fff;
            border-radius: 8px;
            padding: 16px 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 300px;
            animation: slideIn 0.3s ease-out;
        }

        @keyframes slideIn {
            from {
                transform: translateX(400px);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        .jpp-toast.success {
            border-left: 4px solid #00a32a;
        }

        .jpp-toast.error {
            border-left: 4px solid #d63638;
        }

        .jpp-toast-icon {
            font-size: 20px;
        }

        .jpp-toast-message {
            flex: 1;
            color: #1d2327;
        }

        .jpp-toast-close {
            background: none;
            border: none;
            cursor: pointer;
            font-size: 18px;
            color: #646970;
            padding: 0;
            line-height: 1;
        }

        /* Mobile Header */
        .jpp-mobile-header {
            display: none;
            background: #fff;
            border-bottom: 1px solid #e1e1e1;
            padding: 16px 20px;
            align-items: center;
            gap: 16px;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .jpp-mobile-header h2 {
            margin: 0;
            font-size: 18px;
            color: #1d2327;
        }

        .jpp-menu-toggle {
            display: flex;
            flex-direction: column;
            background: none;
            border: none;
            padding: 8px;
            cursor: pointer;
            gap: 4px;
        }

        .jpp-menu-toggle span {
            width: 20px;
            height: 2px;
            background: #1d2327;
            transition: 0.3s;
            border-radius: 2px;
        }

        /* Mobile Backdrop */
        .jpp-mobile-backdrop {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 999;
            opacity: 0;
            transition: opacity 0.3s;
        }

        .jpp-mobile-backdrop.active {
            display: block;
            opacity: 1;
        }

        .jpp-dashboard-layout {
            display: flex;
            min-height: calc(100vh - 80px);
        }

        /* Sidebar */
        .jpp-sidebar {
            width: 280px;
            background: #fff;
            border-right: 1px solid #e1e1e1;
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .jpp-sidebar-header {
            padding: 24px 20px;
            border-bottom: 1px solid #e1e1e1;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .jpp-sidebar-header h3 {
            margin: 0;
            color: #1d2327;
            font-size: 18px;
        }

        .jpp-sidebar-close {
            display: none;
            background: none;
            border: none;
            font-size: 28px;
            cursor: pointer;
            color: #646970;
            line-height: 1;
            padding: 0;
        }

        .jpp-sidebar-nav {
            flex: 1;
            padding: 20px 0;
        }

        .jpp-nav-item {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            text-decoration: none;
            color: #646970;
            border: none;
            background: none;
            width: 100%;
            text-align: left;
            border-left: 3px solid transparent;
            transition: all 0.2s;
            gap: 12px;
            cursor: pointer;
        }

        .jpp-nav-item:hover {
            background: #f6f7f7;
            color: #1d2327;
        }

        .jpp-nav-item.active {
            background: #f0f6ff;
            color: #2271b1;
            border-left-color: #2271b1;
        }

        .jpp-nav-icon {
            font-size: 18px;
            width: 24px;
            text-align: center;
        }

        .jpp-nav-text {
            flex: 1;
            font-weight: 500;
        }

        .jpp-nav-badge {
            background: #d63638;
            color: #fff;
            border-radius: 10px;
            padding: 2px 8px;
            font-size: 11px;
            min-width: 20px;
            text-align: center;
        }

        .jpp-sidebar-footer {
            padding: 20px;
            border-top: 1px solid #e1e1e1;
        }

        /* Main Content */
        .jpp-main-content {
            flex: 1;
            padding: 32px;
            overflow-x: auto;
        }

        .jpp-content-header {
            margin-bottom: 24px;
        }

        .jpp-content-header h1 {
            margin: 0 0 8px 0;
            color: #1d2327;
            font-size: 24px;
        }

        .jpp-content-header p {
            margin: 0;
            color: #646970;
            font-size: 14px;
        }

        /* CRITICAL FIX: Hide inactive tabs */
        .jpp-tab-content {
            display: none;
        }

        .jpp-tab-content.active {
            display: block;
        }

        .jpp-card {
            background: #fff;
            border: 1px solid #e1e1e1;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
        }

        /* Forms */
        .jpp-form-group {
            margin-bottom: 20px;
        }

        .jpp-form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
            color: #1d2327;
            font-size: 14px;
        }

        .jpp-form-group input,
        .jpp-form-group select,
        .jpp-form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #dcdcde;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.2s;
            font-family: inherit;
        }

        .jpp-form-group input:focus,
        .jpp-form-group select:focus,
        .jpp-form-group textarea:focus {
            border-color: #2271b1;
            box-shadow: 0 0 0 2px rgba(34, 113, 177, 0.1);
            outline: none;
        }

        .jpp-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .jpp-form-actions {
            display: flex;
            justify-content: flex-start;
            margin-top: 24px;
        }

        /* Buttons */
        .jpp-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border: 1px solid;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            gap: 8px;
            position: relative;
        }

        .jpp-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .jpp-btn-full {
            width: 100%;
        }

        .jpp-btn-primary {
            background: #2271b1;
            border-color: #2271b1;
            color: #fff;
        }

        .jpp-btn-primary:hover:not(:disabled) {
            background: #135e96;
            border-color: #135e96;
        }

        .jpp-btn-secondary {
            background: #f6f7f7;
            border-color: #dcdcde;
            color: #3c434a;
        }

        .jpp-btn-secondary:hover:not(:disabled) {
            background: #f0f0f1;
            border-color: #c3c4c7;
        }

        .jpp-btn-danger {
            background: #d63638;
            border-color: #d63638;
            color: #fff;
        }

        .jpp-btn-danger:hover:not(:disabled) {
            background: #c32224;
            border-color: #c32224;
        }

        .jpp-btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }

        /* Tables */
        .jpp-table-wrapper {
            overflow-x: auto;
        }

        .jpp-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .jpp-table th,
        .jpp-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e1e1e1;
        }

        .jpp-table th {
            font-weight: 600;
            color: #1d2327;
            background: #f6f7f7;
            white-space: nowrap;
        }

        .jpp-table td {
            color: #3c434a;
        }

        .jpp-table-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .jpp-job-type-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
        }

        /* Notifications */
        .jpp-notification-item {
            padding: 16px;
            border: 1px solid #e1e1e1;
            border-radius: 6px;
            margin-bottom: 12px;
            background: #f8f9fa;
            transition: all 0.2s;
        }

        .jpp-notification-item:hover {
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .jpp-notification-time {
            font-size: 12px;
            color: #646970;
            margin-top: 4px;
        }

        .jpp-notification-details {
            margin-top: 8px;
            font-size: 13px;
            background: white;
            padding: 12px;
            border-radius: 4px;
            line-height: 1.6;
        }

        .jpp-notification-details strong {
            color: #1d2327;
        }

        /* Loading & Empty States */
        .jpp-loading {
            text-align: center;
            padding: 40px 20px;
            color: #646970;
        }

        .jpp-spinner {
            border: 3px solid #f3f3f3;
            border-top: 3px solid #2271b1;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 0 auto 16px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .jpp-empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #646970;
        }

        .jpp-empty-state-icon {
            font-size: 48px;
            margin-bottom: 16px;
        }

        .jpp-empty-state h3 {
            margin: 0 0 8px 0;
            color: #1d2327;
            font-size: 18px;
        }

        .jpp-empty-state p {
            margin: 0 0 20px 0;
            color: #646970;
        }

        /* Modal */
        .jpp-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 10000;
        }

        .jpp-modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .jpp-modal-backdrop {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
        }

        .jpp-modal-dialog {
            position: relative;
            background: #fff;
            border-radius: 8px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            animation: modalSlideIn 0.3s ease-out;
        }

        @keyframes modalSlideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .jpp-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e1e1e1;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .jpp-modal-header h3 {
            margin: 0;
            color: #1d2327;
            font-size: 18px;
        }

        .jpp-modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #646970;
            line-height: 1;
            padding: 0;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 4px;
            transition: all 0.2s;
        }

        .jpp-modal-close:hover {
            background: #f6f7f7;
            color: #1d2327;
        }

        .jpp-modal-body {
            padding: 24px;
            flex: 1;
            overflow-y: auto;
        }

        .jpp-modal-footer {
            padding: 20px 24px;
            border-top: 1px solid #e1e1e1;
            display: flex;
            gap: 12px;
            justify-content: flex-end;
        }

        /* Mobile Styles */
        @media (max-width: 768px) {
            .jpp-mobile-header {
                display: flex;
            }

            .jpp-dashboard-layout {
                min-height: calc(100vh - 57px);
            }

            .jpp-sidebar {
                position: fixed;
                top: 0;
                left: -100%;
                width: 280px;
                height: 100%;
                z-index: 1000;
                transition: left 0.3s ease;
            }

            .jpp-sidebar.active {
                left: 0;
            }

            .jpp-sidebar-close {
                display: block;
            }

            .jpp-main-content {
                padding: 20px;
                width: 100%;
            }

            .jpp-content-header h1 {
                font-size: 20px;
            }

            .jpp-card {
                padding: 16px;
            }

            .jpp-form-grid {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .jpp-table {
                font-size: 13px;
            }

            .jpp-table th,
            .jpp-table td {
                padding: 10px 8px;
            }

            .jpp-table-actions {
                flex-direction: column;
                gap: 6px;
            }

            .jpp-table-actions .jpp-btn {
                width: 100%;
                justify-content: center;
            }

            .jpp-modal-dialog {
                width: 95%;
                max-height: 95vh;
            }

            .jpp-modal-body {
                padding: 20px;
            }

            .jpp-modal-footer {
                flex-direction: column-reverse;
            }

            .jpp-modal-footer .jpp-btn {
                width: 100%;
            }

            .jpp-toast-container {
                left: 10px;
                right: 10px;
                top: 70px;
            }

            .jpp-toast {
                min-width: auto;
                width: 100%;
            }
        }

        /* Utility Classes */
        .jpp-text-muted {
            color: #646970;
        }

        .jpp-text-success {
            color: #00a32a;
        }

        .jpp-text-danger {
            color: #d63638;
        }
        </style>

        <script>
        jQuery(document).ready(function($) {
            'use strict';

            // Configuration
            const config = {
                ajaxUrl: '<?php echo admin_url('admin-ajax.php'); ?>',
                nonce: '<?php echo $ajax_nonce; ?>',
                currentTab: 'profile',
                isLoading: false
            };

            // Toast Notification System
            const Toast = {
                show: function(message, type = 'success') {
                    const id = 'toast-' + Date.now();
                    const icon = type === 'success' ? '✓' : '✕';

                    const toast = $(`
                        <div class="jpp-toast ${type}" id="${id}">
                            <span class="jpp-toast-icon">${icon}</span>
                            <span class="jpp-toast-message">${message}</span>
                            <button class="jpp-toast-close">&times;</button>
                        </div>
                    `);

                    $('#jppToastContainer').append(toast);

                    // Auto dismiss after 5 seconds
                    setTimeout(() => {
                        this.dismiss(id);
                    }, 5000);

                    // Manual dismiss
                    toast.find('.jpp-toast-close').on('click', () => {
                        this.dismiss(id);
                    });
                },

                dismiss: function(id) {
                    $('#' + id).fadeOut(300, function() {
                        $(this).remove();
                    });
                }
            };

            // Button Loading State
            const ButtonLoader = {
                start: function($btn) {
                    $btn.prop('disabled', true);
                    $btn.find('.btn-text').hide();
                    $btn.find('.btn-loader').show();
                },

                stop: function($btn) {
                    $btn.prop('disabled', false);
                    $btn.find('.btn-text').show();
                    $btn.find('.btn-loader').hide();
                }
            };

            // Tab Management
            const TabManager = {
                switch: function(tabName) {
                    if (config.isLoading) return;

                    // Update UI
                    $('.jpp-tab-content').removeClass('active');
                    $('.jpp-nav-item').removeClass('active');

                    $('#' + tabName + 'Tab').addClass('active');
                    $('.jpp-nav-item[data-tab="' + tabName + '"]').addClass('active');

                    config.currentTab = tabName;

                    // Load data only when switching to tab
                    if (tabName === 'listings') {
                        this.loadListings();
                    } else if (tabName === 'notifications') {
                        this.loadNotifications();
                    }

                    // Close mobile menu
                    MobileMenu.close();
                },

                loadListings: function() {
                    config.isLoading = true;
                    $('#listingsTableContainer').html(`
                        <div class="jpp-loading">
                            <div class="jpp-spinner"></div>
                            <p>Loading your listings...</p>
                        </div>
                    `);

                    $.ajax({
                        url: config.ajaxUrl,
                        type: 'POST',
                        data: {
                            action: 'jpp_get_dashboard_data',
                            nonce: config.nonce
                        },
                        success: function(response) {
                            config.isLoading = false;
                            if (response.success) {
                                ListingsView.render(response.data);
                                // Update badge
                                const count = response.data.length;
                                if (count > 0) {
                                    $('#listingsCount').text(count).show();
                                } else {
                                    $('#listingsCount').hide();
                                }
                            } else {
                                $('#listingsTableContainer').html(`
                                    <div class="jpp-empty-state">
                                        <div class="jpp-empty-state-icon">⚠️</div>
                                        <h3>Error Loading Listings</h3>
                                        <p>${response.data || 'Please try again'}</p>
                                        <button class="jpp-btn jpp-btn-primary" onclick="location.reload()">Reload Page</button>
                                    </div>
                                `);
                            }
                        },
                        error: function() {
                            config.isLoading = false;
                            $('#listingsTableContainer').html(`
                                <div class="jpp-empty-state">
                                    <div class="jpp-empty-state-icon">⚠️</div>
                                    <h3>Connection Error</h3>
                                    <p>Unable to load listings. Please check your internet connection.</p>
                                    <button class="jpp-btn jpp-btn-primary" onclick="location.reload()">Retry</button>
                                </div>
                            `);
                        }
                    });
                },

                loadNotifications: function() {
                    config.isLoading = true;
                    $('#notificationsContainer').html(`
                        <div class="jpp-loading">
                            <div class="jpp-spinner"></div>
                            <p>Loading notifications...</p>
                        </div>
                    `);

                    $.ajax({
                        url: config.ajaxUrl,
                        type: 'POST',
                        data: {
                            action: 'jpp_get_notifications',
                            nonce: config.nonce
                        },
                        success: function(response) {
                            config.isLoading = false;
                            if (response.success) {
                                NotificationsView.render(response.data);
                                // Update badge
                                const count = response.data.length;
                                if (count > 0) {
                                    $('#notificationsCount').text(count).show();
                                } else {
                                    $('#notificationsCount').hide();
                                }
                            } else {
                                $('#notificationsContainer').html(`
                                    <div class="jpp-empty-state">
                                        <div class="jpp-empty-state-icon">⚠️</div>
                                        <h3>Error Loading Notifications</h3>
                                        <p>${response.data || 'Please try again'}</p>
                                    </div>
                                `);
                            }
                        },
                        error: function() {
                            config.isLoading = false;
                            $('#notificationsContainer').html(`
                                <div class="jpp-empty-state">
                                    <div class="jpp-empty-state-icon">⚠️</div>
                                    <h3>Connection Error</h3>
                                    <p>Unable to load notifications.</p>
                                </div>
                            `);
                        }
                    });
                }
            };

            // Listings View
            const ListingsView = {
                render: function(listings) {
                    if (listings.length === 0) {
                        $('#listingsTableContainer').html(`
                            <div class="jpp-empty-state">
                                <div class="jpp-empty-state-icon">💼</div>
                                <h3>No listings yet</h3>
                                <p>Create your first job listing to get started</p>
                                <a href="<?php echo esc_url(home_url('/list-now/')); ?>" class="jpp-btn jpp-btn-primary">
                                    + Create Listing
                                </a>
                            </div>
                        `);
                        return;
                    }

                    let html = '<div class="jpp-table-wrapper"><table class="jpp-table"><thead><tr>';
                    html += '<th>Title</th><th>Type</th><th>Category</th><th>Views</th><th>Date</th><th>Actions</th>';
                    html += '</tr></thead><tbody>';

                    listings.forEach(listing => {
                        const type = listing.listing_type === 'hiring' ?
                            '<span class="jpp-job-type-badge"><span style="color: #2271b1;">💼</span> Hiring</span>' :
                            '<span class="jpp-job-type-badge"><span style="color: #d63638;">🔍</span> Seeking</span>';
                        const date = new Date(listing.created_at).toLocaleDateString();
                        const category = listing.job_category ?
                            `<span class="jpp-text-muted">${this.escapeHtml(listing.job_category)}</span>` :
                            '<span class="jpp-text-muted">-</span>';

                        html += `<tr>
                            <td><strong>${this.escapeHtml(listing.job_title)}</strong></td>
                            <td>${type}</td>
                            <td>${category}</td>
                            <td>${listing.views || 0}</td>
                            <td>${date}</td>
                            <td>
                                <div class="jpp-table-actions">
                                    <button class="jpp-btn jpp-btn-primary jpp-btn-sm jpp-edit-btn" data-id="${listing.id}">
                                        Edit
                                    </button>
                                    <button class="jpp-btn jpp-btn-danger jpp-btn-sm jpp-delete-btn" data-id="${listing.id}">
                                        Delete
                                    </button>
                                </div>
                            </td>
                        </tr>`;
                    });

                    html += '</tbody></table></div>';
                    $('#listingsTableContainer').html(html);
                },

                escapeHtml: function(text) {
                    const map = {
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#039;'
                    };
                    return String(text).replace(/[&<>"']/g, m => map[m]);
                }
            };

            // Notifications View
            const NotificationsView = {
                render: function(notifications) {
                    if (notifications.length === 0) {
                        $('#notificationsContainer').html(`
                            <div class="jpp-empty-state">
                                <div class="jpp-empty-state-icon">🔔</div>
                                <h3>No notifications</h3>
                                <p>You'll see job applications here when users apply to your listings</p>
                            </div>
                        `);
                        return;
                    }

                    let html = '';
                    notifications.forEach(notif => {
                        const date = new Date(notif.applied_at).toLocaleString();

                        html += `<div class="jpp-notification-item">
                            <div style="display: flex; align-items: start; gap: 12px;">
                                <div style="background: #2271b1; color: white; border-radius: 50%; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0;">
                                    👤
                                </div>
                                <div style="flex: 1;">
                                    <strong>${ListingsView.escapeHtml(notif.applicant_name)}</strong> applied for
                                    <strong>${ListingsView.escapeHtml(notif.job_title)}</strong>
                                    <div class="jpp-notification-time">📅 ${date}</div>
                                    <div class="jpp-notification-details">
                                        <div><strong>Email:</strong> <a href="mailto:${notif.applicant_email}">${ListingsView.escapeHtml(notif.applicant_email)}</a></div>
                                        ${notif.applicant_phone ? `<div><strong>Phone:</strong> <a href="tel:${notif.applicant_phone}">${ListingsView.escapeHtml(notif.applicant_phone)}</a></div>` : ''}
                                        ${notif.message ? `<div style="margin-top: 8px;"><strong>Message:</strong><br>${ListingsView.escapeHtml(notif.message)}</div>` : ''}
                                    </div>
                                </div>
                            </div>
                        </div>`;
                    });

                    $('#notificationsContainer').html(html);
                }
            };

            // Mobile Menu Management
            const MobileMenu = {
                open: function() {
                    $('#sidebar').addClass('active');
                    $('#mobileBackdrop').addClass('active');
                    $('body').css('overflow', 'hidden');
                },

                close: function() {
                    $('#sidebar').removeClass('active');
                    $('#mobileBackdrop').removeClass('active');
                    $('body').css('overflow', '');
                }
            };

            // Modal Management
            const Modal = {
                open: function(modalId) {
                    $('#' + modalId).addClass('active');
                    $('body').css('overflow', 'hidden');
                },

                close: function(modalId) {
                    $('#' + modalId).removeClass('active');
                    $('body').css('overflow', '');
                }
            };

            // Event Handlers

            // Tab navigation
            $('.jpp-nav-item').on('click', function() {
                const tab = $(this).data('tab');
                TabManager.switch(tab);
            });

            // Mobile menu
            $('#mobileMenuToggle').on('click', MobileMenu.open);
            $('#sidebarClose, #mobileBackdrop').on('click', MobileMenu.close);

            // Profile form
            $('#profileForm').on('submit', function(e) {
                e.preventDefault();

                const $btn = $('#saveProfileBtn');
                const formData = $(this).serialize();

                // Validate
                const displayName = $('#displayName').val().trim();
                const userEmail = $('#userEmail').val().trim();

                if (!displayName || !userEmail) {
                    Toast.show('Please fill in all required fields', 'error');
                    return;
                }

                if (!userEmail.match(/^[^\s@]+@[^\s@]+\.[^\s@]+$/)) {
                    Toast.show('Please enter a valid email address', 'error');
                    return;
                }

                ButtonLoader.start($btn);

                $.ajax({
                    url: config.ajaxUrl,
                    type: 'POST',
                    data: formData + '&action=jpp_update_user_profile&nonce=' + config.nonce,
                    success: function(response) {
                        ButtonLoader.stop($btn);
                        if (response.success) {
                            Toast.show('Profile updated successfully!', 'success');
                        } else {
                            Toast.show(response.data || 'Failed to update profile', 'error');
                        }
                    },
                    error: function() {
                        ButtonLoader.stop($btn);
                        Toast.show('Connection error. Please try again.', 'error');
                    }
                });
            });

            // Delete listing
            $(document).on('click', '.jpp-delete-btn', function() {
                if (!confirm('Are you sure you want to delete this listing? This action cannot be undone.')) {
                    return;
                }

                const $btn = $(this);
                const jobId = $btn.data('id');

                $btn.prop('disabled', true).text('Deleting...');

                $.ajax({
                    url: config.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'jpp_delete_job_listing',
                        job_id: jobId,
                        nonce: config.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            Toast.show('Listing deleted successfully!', 'success');
                            TabManager.loadListings();
                        } else {
                            $btn.prop('disabled', false).text('Delete');
                            Toast.show(response.data || 'Failed to delete listing', 'error');
                        }
                    },
                    error: function() {
                        $btn.prop('disabled', false).text('Delete');
                        Toast.show('Connection error. Please try again.', 'error');
                    }
                });
            });

            // Edit listing
            $(document).on('click', '.jpp-edit-btn', function() {
                const jobId = $(this).data('id');
                JobEditor.open(jobId);
            });

            // Job Editor
            const JobEditor = {
                open: function(jobId) {
                    $.ajax({
                        url: config.ajaxUrl,
                        type: 'POST',
                        data: {
                            action: 'jpp_get_job_data',
                            job_id: jobId,
                            nonce: config.nonce
                        },
                        success: function(response) {
                            if (response.success) {
                                const job = response.data;

                                $('#editJobId').val(job.id);
                                $('#editJobTitle').val(job.job_title);
                                $('#editJobCategory').val(job.job_category || '');
                                $('#editCompanyName').val(job.company_name || '');
                                $('#editLocation').val(job.location || '');
                                $('#editJobType').val(job.job_type || '');
                                $('#editSalaryRange').val(job.salary_range || '');
                                $('#editDescription').val(job.description || '');

                                Modal.open('editJobModal');
                            } else {
                                Toast.show(response.data || 'Failed to load job data', 'error');
                            }
                        },
                        error: function() {
                            Toast.show('Connection error. Please try again.', 'error');
                        }
                    });
                },

                save: function() {
                    const $btn = $('#updateJobBtn');
                    const formData = $('#editJobForm').serialize();

                    // Validate
                    const jobTitle = $('#editJobTitle').val().trim();
                    const description = $('#editDescription').val().trim();

                    if (!jobTitle || !description) {
                        Toast.show('Please fill in all required fields', 'error');
                        return;
                    }

                    ButtonLoader.start($btn);

                    $.ajax({
                        url: config.ajaxUrl,
                        type: 'POST',
                        data: formData + '&action=jpp_update_job_listing&nonce=' + config.nonce,
                        success: function(response) {
                            ButtonLoader.stop($btn);
                            if (response.success) {
                                Toast.show('Listing updated successfully!', 'success');
                                Modal.close('editJobModal');
                                TabManager.loadListings();
                            } else {
                                Toast.show(response.data || 'Failed to update listing', 'error');
                            }
                        },
                        error: function() {
                            ButtonLoader.stop($btn);
                            Toast.show('Connection error. Please try again.', 'error');
                        }
                    });
                }
            };

            // Update job button
            $('#updateJobBtn').on('click', function() {
                JobEditor.save();
            });

            // Modal close handlers
            $('.jpp-modal-close, .jpp-modal-backdrop').on('click', function() {
                Modal.close('editJobModal');
            });

            // Prevent modal close when clicking inside dialog
            $('.jpp-modal-dialog').on('click', function(e) {
                e.stopPropagation();
            });

            // Initialize - DO NOT pre-load all tabs
            // This was the bug - it was loading notifications immediately
            // Now we only load data when user switches to that tab

        });
        </script>
        <?php
        return ob_get_clean();
    }

    // AJAX Handlers
    public function update_user_profile() {
        check_ajax_referer('jpp_dashboard_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error('Please log in');
        }

        $user_id = get_current_user_id();

        // Validate input
        $display_name = sanitize_text_field($_POST['display_name']);
        $user_email = sanitize_email($_POST['user_email']);

        if (empty($display_name) || empty($user_email)) {
            wp_send_json_error('All fields are required');
        }

        if (!is_email($user_email)) {
            wp_send_json_error('Invalid email address');
        }

        // Check if email is already used by another user
        $email_exists = email_exists($user_email);
        if ($email_exists && $email_exists != $user_id) {
            wp_send_json_error('Email already in use by another account');
        }

        $user_data = array(
            'ID' => $user_id,
            'display_name' => $display_name,
            'user_email' => $user_email
        );

        $result = wp_update_user($user_data);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success('Profile updated successfully');
        }
    }

    public function get_dashboard_data() {
        check_ajax_referer('jpp_dashboard_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error('Please log in');
        }

        global $wpdb;
        $user_id = get_current_user_id();

        $listings = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}job_listings
            WHERE user_id = %d
            ORDER BY created_at DESC",
            $user_id
        ), ARRAY_A);

        if ($listings === false) {
            wp_send_json_error('Database error occurred');
        }

        wp_send_json_success($listings ? $listings : array());
    }

    public function get_notifications() {
        check_ajax_referer('jpp_dashboard_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error('Please log in');
        }

        global $wpdb;
        $user_id = get_current_user_id();

        $notifications = $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, j.job_title
            FROM {$wpdb->prefix}job_applications a
            JOIN {$wpdb->prefix}job_listings j ON a.job_id = j.id
            WHERE j.user_id = %d
            ORDER BY a.applied_at DESC
            LIMIT 50",
            $user_id
        ), ARRAY_A);

        if ($notifications === false) {
            wp_send_json_error('Database error occurred');
        }

        wp_send_json_success($notifications ? $notifications : array());
    }

    public function delete_job_listing() {
        check_ajax_referer('jpp_dashboard_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error('Please log in');
        }

        global $wpdb;
        $job_id = intval($_POST['job_id']);
        $user_id = get_current_user_id();

        if (!$job_id) {
            wp_send_json_error('Invalid job ID');
        }

        // Verify ownership
        $owner = $wpdb->get_var($wpdb->prepare(
            "SELECT user_id FROM {$wpdb->prefix}job_listings WHERE id = %d",
            $job_id
        ));

        if ($owner != $user_id) {
            wp_send_json_error('Unauthorized: You do not own this listing');
        }

        $result = $wpdb->delete(
            $wpdb->prefix . 'job_listings',
            array('id' => $job_id),
            array('%d')
        );

        if ($result === false) {
            wp_send_json_error('Database error: Failed to delete listing');
        }

        if ($result === 0) {
            wp_send_json_error('Listing not found or already deleted');
        }

        wp_send_json_success('Listing deleted successfully');
    }

    public function get_job_data() {
        check_ajax_referer('jpp_dashboard_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error('Please log in');
        }

        global $wpdb;
        $job_id = intval($_POST['job_id']);
        $user_id = get_current_user_id();

        if (!$job_id) {
            wp_send_json_error('Invalid job ID');
        }

        $job = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}job_listings
            WHERE id = %d AND user_id = %d",
            $job_id, $user_id
        ), ARRAY_A);

        if ($job) {
            wp_send_json_success($job);
        } else {
            wp_send_json_error('Job not found or access denied');
        }
    }

    public function update_job_listing() {
        check_ajax_referer('jpp_dashboard_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error('Please log in');
        }

        global $wpdb;
        $job_id = intval($_POST['job_id']);
        $user_id = get_current_user_id();

        if (!$job_id) {
            wp_send_json_error('Invalid job ID');
        }

        // Verify ownership
        $owner = $wpdb->get_var($wpdb->prepare(
            "SELECT user_id FROM {$wpdb->prefix}job_listings WHERE id = %d",
            $job_id
        ));

        if ($owner != $user_id) {
            wp_send_json_error('Unauthorized: You do not own this listing');
        }

        // Validate input
        $job_title = sanitize_text_field($_POST['job_title']);
        $description = sanitize_textarea_field($_POST['description']);

        if (empty($job_title) || empty($description)) {
            wp_send_json_error('Job title and description are required');
        }

        $data = array(
            'job_title' => $job_title,
            'job_category' => sanitize_text_field($_POST['job_category']),
            'company_name' => sanitize_text_field($_POST['company_name']),
            'location' => sanitize_text_field($_POST['location']),
            'job_type' => sanitize_text_field($_POST['job_type']),
            'salary_range' => sanitize_text_field($_POST['salary_range']),
            'description' => $description
        );

        $result = $wpdb->update(
            $wpdb->prefix . 'job_listings',
            $data,
            array('id' => $job_id),
            array('%s', '%s', '%s', '%s', '%s', '%s', '%s'),
            array('%d')
        );

        if ($result === false) {
            wp_send_json_error('Database error: Failed to update listing');
        }

        wp_send_json_success('Listing updated successfully');
    }
}

// Initialize the dashboard
JobPlatformDashboard::get_instance();
