<?php

add_action('wpcf7_submit', 'cf7_send_to_telegram');

// ✅ FIX: Populate select field course-name từ database động
add_filter('wpcf7_form_tag', 'cf7_populate_course_select', 10, 2);
function cf7_populate_course_select($tag, $unused) {
    // Kiểm tra xem $tag có phải là object không
    if (!is_object($tag)) {
        return $tag;
    }
    
    // Chỉ xử lý select field có name là course-name
    if (!isset($tag->name) || $tag->name !== 'course-name' || !isset($tag->type) || $tag->type !== 'select') {
        return $tag;
    }
    
    global $wpdb;
    $table_courses = $wpdb->prefix . 'cf7_courses';
    
    // Lấy TẤT CẢ khóa học từ database
    $courses_raw = $wpdb->get_results("SELECT course_key, data FROM $table_courses ORDER BY id ASC", ARRAY_A);
    
    if (empty($courses_raw)) {
        return $tag; // Không có khóa học nào
    }
    
    // Xóa options cũ
    $tag->values = [];
    $tag->labels = [];
    
    // Thêm option mặc định
    $tag->values[] = '';
    $tag->labels[] = '-- Chọn khóa học --';
    
    // Thêm các khóa học từ database
    foreach ($courses_raw as $row) {
        $course_data = json_decode($row['data'], true);
        if ($course_data) {
            $course_key = $row['course_key'];
            $course_name = $course_data['course_name'] ?? '';
            
            if (!empty($course_name)) {
                // Format: "course_key:Course Name" để CF7 hiển thị label nhưng submit value là course_key
                $tag->values[] = $course_key . ':' . $course_name;
                $tag->labels[] = $course_name;
            }
        }
    }
    
    return $tag;
}

// Thêm danh sách khóa học nổi bật trực tiếp vào form HTML
add_filter('wpcf7_form_elements', 'cf7_add_featured_courses_to_form_html', 20, 1);
function cf7_add_featured_courses_to_form_html($form) {
    // Chỉ thêm vào form có field course-name
    if (strpos($form, 'course-name') === false) {
        return $form;
    }
    
    // Kiểm tra xem đã có featured courses chưa (tránh trùng lặp)
    if (strpos($form, 'cf7-featured-courses-wrapper') !== false) {
        return $form;
    }
    
    $featured_html = cf7_get_featured_courses_html();
    if (!empty($featured_html)) {
        // Thêm vào đầu form
        $form = $featured_html . $form;
    }
    
    return $form;
}

// Thêm danh sách khóa học nổi bật bằng JavaScript (backup method)
add_action('wp_footer', 'cf7_inject_featured_courses_js');
function cf7_inject_featured_courses_js() {
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Đợi một chút để đảm bảo CF7 đã render xong
        setTimeout(function() {
            // Tìm form CF7 có field course-name
            var courseNameField = document.querySelector('select[name="course-name"], select[name*="course-name"]');
            if (!courseNameField) {
                console.log('CF7 Featured Courses: Course name field not found');
                return;
            }
            
            // Kiểm tra xem đã có featured courses chưa (tránh trùng lặp)
            if (document.querySelector('.cf7-featured-courses-wrapper')) {
                console.log('CF7 Featured Courses: Already exists');
                return;
            }
            
            // Tìm form hoặc container - ưu tiên .cf7-custom-form
            var formElement = courseNameField.closest('.cf7-custom-form');
            if (!formElement) {
                formElement = courseNameField.closest('form, .wpcf7');
            }
            if (!formElement) {
                formElement = courseNameField.closest('div');
            }
            
            if (!formElement) {
                console.log('CF7 Featured Courses: Form element not found');
                return;
            }
            
            // Tìm vị trí chèn - trước form/container
            var insertTarget = formElement.parentElement;
            if (!insertTarget) {
                insertTarget = formElement;
            }
            
            // Gọi AJAX để lấy HTML
            var formData = new FormData();
            formData.append('action', 'cf7_get_featured_courses_html');
            
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                if (data.success && data.data && data.data.html) {
                    // Tạo container và chèn HTML
                    var container = document.createElement('div');
                    container.innerHTML = data.data.html;
                    
                    // Lấy element đầu tiên từ container
                    var featuredElement = container.firstElementChild;
                    
                    if (featuredElement) {
                        // Chèn vào trước form
                        if (formElement.parentElement) {
                            formElement.parentElement.insertBefore(featuredElement, formElement);
                        } else {
                            insertTarget.insertBefore(featuredElement, insertTarget.firstChild);
                        }
                        console.log('CF7 Featured Courses: Successfully loaded');
                    }
                } else {
                    console.log('CF7 Featured Courses: No data returned', data);
                }
            })
            .catch(error => {
                console.error('CF7 Featured Courses Error:', error);
            });
        }, 500);
    });
    </script>
    <?php
}

// AJAX endpoint để lấy HTML featured courses
add_action('wp_ajax_cf7_get_featured_courses_html', 'cf7_get_featured_courses_html_ajax');
add_action('wp_ajax_nopriv_cf7_get_featured_courses_html', 'cf7_get_featured_courses_html_ajax');
function cf7_get_featured_courses_html_ajax() {
    $html = cf7_get_featured_courses_html();
    wp_send_json_success(['html' => $html]);
}

// Function lấy HTML danh sách khóa học nổi bật
function cf7_get_featured_courses_html($limit = 3) {
    global $wpdb;
    $table_courses = $wpdb->prefix . 'cf7_courses';
    
    // Lấy tất cả khóa học từ database
    $courses_raw = $wpdb->get_results("SELECT course_key, data FROM $table_courses ORDER BY id ASC", ARRAY_A);
    $courses_list = [];
    
    foreach ($courses_raw as $row) {
        $course_data = json_decode($row['data'], true);
        if ($course_data) {
            $courses_list[] = [
                'key' => $row['course_key'],
                'name' => $course_data['course_name'] ?? '',
                'price' => floatval($course_data['price'] ?? 0),
                'teacher' => $course_data['teacher'] ?? '',
                'duration' => $course_data['duration'] ?? '',
                'start_date' => $course_data['start_date'] ?? '',
                'end_date' => $course_data['end_date'] ?? ''
            ];
        }
    }
    
    // Sắp xếp theo giá cao nhất
    usort($courses_list, function($a, $b) {
        return $b['price'] - $a['price'];
    });
    
    // Lấy số lượng hiển thị
    $courses_list = array_slice($courses_list, 0, $limit);
    
    if (empty($courses_list)) {
        return '';
    }
    
    $output = '<style>
    .cf7-featured-courses-wrapper {
        max-width: 1200px;
        margin: 0 auto 40px;
        padding: 0 20px;
    }
    .cf7-featured-courses-title {
        text-align: center;
        margin-bottom: 40px;
        position: relative;
    }
    .cf7-featured-courses-title h3 {
        font-size: 32px;
        font-weight: 700;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        background-clip: text;
        margin: 0;
        padding: 0;
        display: inline-block;
    }
    .cf7-featured-courses-title::after {
        content: "";
        display: block;
        width: 60px;
        height: 4px;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        margin: 15px auto 0;
        border-radius: 2px;
    }
    .cf7-courses-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 30px;
        margin-bottom: 30px;
    }
    .cf7-course-card {
        background: #ffffff;
        border-radius: 16px;
        padding: 0;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        overflow: hidden;
        border: 1px solid #f0f0f0;
        position: relative;
    }
    .cf7-course-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 12px 40px rgba(102, 126, 234, 0.2);
        border-color: #667eea;
    }
    .cf7-course-card-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        padding: 20px;
        color: #fff;
        position: relative;
    }
    .cf7-course-card-header::after {
        content: "";
        position: absolute;
        bottom: -20px;
        left: 50%;
        transform: translateX(-50%);
        width: 0;
        height: 0;
        border-left: 20px solid transparent;
        border-right: 20px solid transparent;
        border-top: 20px solid #764ba2;
    }
    .cf7-course-name {
        font-size: 20px;
        font-weight: 700;
        margin: 0 0 8px 0;
        line-height: 1.3;
    }
    .cf7-course-teacher {
        font-size: 14px;
        opacity: 0.9;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .cf7-course-body {
        padding: 30px 20px 20px;
    }
    .cf7-course-price {
        font-size: 28px;
        font-weight: 800;
        color: #e74c3c;
        margin: 0 0 20px 0;
        display: flex;
        align-items: baseline;
        gap: 4px;
    }
    .cf7-course-price-currency {
        font-size: 16px;
        font-weight: 600;
        color: #c0392b;
    }
    .cf7-course-meta {
        display: flex;
        flex-direction: column;
        gap: 12px;
        margin-top: 20px;
        padding-top: 20px;
        border-top: 1px solid #f0f0f0;
    }
    .cf7-course-meta-item {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 14px;
        color: #555;
    }
    .cf7-course-meta-icon {
        width: 20px;
        height: 20px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #f8f9fa;
        border-radius: 6px;
        font-size: 12px;
    }
    .cf7-course-time {
        background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        color: #fff;
        padding: 8px 12px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        margin-top: 15px;
        text-align: center;
        box-shadow: 0 4px 15px rgba(245, 87, 108, 0.3);
    }
    @media (max-width: 768px) {
        .cf7-courses-grid {
            grid-template-columns: 1fr;
            gap: 20px;
        }
        .cf7-featured-courses-title h3 {
            font-size: 24px;
        }
    }
    </style>';
    
    $output .= '<div class="cf7-featured-courses-wrapper">';
    $output .= '<div class="cf7-featured-courses-title">';
    $output .= '<h3>🌟 Khóa Học Nổi Bật</h3>';
    $output .= '</div>';
    $output .= '<div class="cf7-courses-grid">';
    
    foreach ($courses_list as $course) {
        $start_formatted = !empty($course['start_date']) ? date('d/m/Y', strtotime($course['start_date'])) : '';
        $end_formatted = !empty($course['end_date']) ? date('d/m/Y', strtotime($course['end_date'])) : '';
        $time_info = ($start_formatted && $end_formatted) ? "<div class='cf7-course-time'>📅 {$start_formatted} - {$end_formatted}</div>" : '';
        
        $output .= '<div class="cf7-course-card">';
        $output .= '<div class="cf7-course-card-header">';
        $output .= '<div class="cf7-course-name">' . esc_html($course['name']) . '</div>';
        $output .= '<div class="cf7-course-teacher">👨‍🏫 ' . esc_html($course['teacher']) . '</div>';
        $output .= '</div>';
        $output .= '<div class="cf7-course-body">';
        $output .= '<div class="cf7-course-price">';
        $output .= '<span class="cf7-course-price-currency">💰</span>';
        $output .= '<span>' . number_format($course['price']) . '</span>';
        $output .= '<span class="cf7-course-price-currency" style="font-size: 14px; margin-left: 4px;">VNĐ</span>';
        $output .= '</div>';
        $output .= '<div class="cf7-course-meta">';
        $output .= '<div class="cf7-course-meta-item">';
        $output .= '<span class="cf7-course-meta-icon">⏱️</span>';
        $output .= '<span><strong>Thời lượng:</strong> ' . esc_html($course['duration']) . '</span>';
        $output .= '</div>';
        $output .= '</div>';
        $output .= $time_info;
        $output .= '</div>';
        $output .= '</div>';
    }
    
    $output .= '</div></div>';
    
    return $output;
}

// Shortcode hiển thị danh sách khóa học nổi bật (giá cao nhất) - giữ lại để dùng ở nơi khác nếu cần
add_shortcode('cf7_featured_courses', 'cf7_display_featured_courses');
function cf7_display_featured_courses($atts) {
    $limit = isset($atts['limit']) ? intval($atts['limit']) : 3;
    return cf7_get_featured_courses_html($limit);
}

// ✅ FIX: AJAX endpoint để lấy danh sách TẤT CẢ khóa học
add_action('wp_ajax_cf7_get_all_courses', 'cf7_get_all_courses_ajax');
add_action('wp_ajax_nopriv_cf7_get_all_courses', 'cf7_get_all_courses_ajax');
function cf7_get_all_courses_ajax() {
    global $wpdb;
    $table_courses = $wpdb->prefix . 'cf7_courses';
    
    // Lấy TẤT CẢ khóa học từ database
    $courses_raw = $wpdb->get_results("SELECT course_key, data FROM $table_courses ORDER BY id ASC", ARRAY_A);
    $courses_list = [];
    
    foreach ($courses_raw as $row) {
        $course_data = json_decode($row['data'], true);
        if ($course_data) {
            $courses_list[] = [
                'key' => $row['course_key'],
                'name' => $course_data['course_name'] ?? ''
            ];
        }
    }
    
    wp_send_json_success(['courses' => $courses_list]);
}

// AJAX endpoint để lấy thông tin khóa học
add_action('wp_ajax_cf7_get_course_info', 'cf7_get_course_info_ajax');
add_action('wp_ajax_nopriv_cf7_get_course_info', 'cf7_get_course_info_ajax');
function cf7_get_course_info_ajax() {
    $course_key = isset($_POST['course_key']) ? sanitize_text_field($_POST['course_key']) : '';
    
    if (empty($course_key)) {
        wp_send_json_error(['message' => 'Course key is required']);
        return;
    }
    
    global $wpdb;
    $table_courses = $wpdb->prefix . 'cf7_courses';
    
    $course_row = $wpdb->get_row($wpdb->prepare(
        "SELECT data FROM {$table_courses} WHERE course_key = %s",
        $course_key
    ));
    
    if (!$course_row) {
        wp_send_json_error(['message' => 'Course not found']);
        return;
    }
    
    $course_data = json_decode($course_row->data, true);
    if (!$course_data) {
        wp_send_json_error(['message' => 'Invalid course data']);
        return;
    }
    
    $start_formatted = !empty($course_data['start_date']) ? date('d/m/Y', strtotime($course_data['start_date'])) : '';
    $end_formatted = !empty($course_data['end_date']) ? date('d/m/Y', strtotime($course_data['end_date'])) : '';
    
    wp_send_json_success([
        'start_date' => $start_formatted,
        'end_date' => $end_formatted,
        'duration' => $course_data['duration'] ?? ''
    ]);
}

// Thêm script để hiển thị thời gian khi chọn khóa học
add_action('wp_footer', 'cf7_course_time_display_script');
function cf7_course_time_display_script() {
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Tìm select khóa học trong form CF7
        var courseSelect = document.querySelector('select[name="course-name"]');
        if (!courseSelect) return;
        
        // ✅ FIX: Populate select field từ database
        var formData = new FormData();
        formData.append('action', 'cf7_get_all_courses');
        
        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.data && data.data.courses && data.data.courses.length > 0) {
                // Lưu giá trị đã chọn (nếu có)
                var currentValue = courseSelect.value;
                
                // Xóa tất cả options (trừ option đầu tiên nếu có)
                var firstOption = courseSelect.querySelector('option[value=""]');
                courseSelect.innerHTML = '';
                
                // Thêm option mặc định
                if (firstOption) {
                    courseSelect.appendChild(firstOption);
                } else {
                    var defaultOption = document.createElement('option');
                    defaultOption.value = '';
                    defaultOption.textContent = '-- Chọn khóa học --';
                    courseSelect.appendChild(defaultOption);
                }
                
                // Thêm các khóa học từ database
                data.data.courses.forEach(function(course) {
                    if (course.name) {
                        var option = document.createElement('option');
                        // Format: "course_key:Course Name" để CF7 hiển thị label nhưng submit value là course_key
                        option.value = course.key + ':' + course.name;
                        option.textContent = course.name;
                        courseSelect.appendChild(option);
                    }
                });
                
                // Khôi phục giá trị đã chọn (nếu có)
                if (currentValue) {
                    courseSelect.value = currentValue;
                }
                
                console.log('CF7 Courses: Populated ' + data.data.courses.length + ' courses');
            }
        })
        .catch(error => {
            console.error('CF7 Courses Error:', error);
        });
        
        // Tạo div để hiển thị thời gian
        var timeDisplay = document.createElement('div');
        timeDisplay.id = 'cf7-course-time-display';
        timeDisplay.style.cssText = 'margin-top: 8px; padding: 10px; background: #f4f8ff; border: 1px solid #d0e6ff; border-radius: 8px; font-size: 13px; color: #34495e; display: none;';
        
        // Chèn div vào sau select
        courseSelect.parentNode.insertBefore(timeDisplay, courseSelect.nextSibling);
        
        // Xử lý khi chọn khóa học
        courseSelect.addEventListener('change', function() {
            var selectedValue = this.value;
            if (!selectedValue) {
                timeDisplay.style.display = 'none';
                return;
            }
            
            // Tách course_key từ format "key:Label"
            var courseKey = selectedValue;
            if (selectedValue.indexOf(':') !== -1) {
                courseKey = selectedValue.split(':')[0];
            }
            
            // Hiển thị loading
            timeDisplay.style.display = 'block';
            timeDisplay.innerHTML = '⏳ Đang tải thông tin...';
            
            // Gọi AJAX để lấy thông tin khóa học
            var formData = new FormData();
            formData.append('action', 'cf7_get_course_info');
            formData.append('course_key', courseKey);
            
            fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data.start_date && data.data.end_date) {
                    timeDisplay.innerHTML = '📅 <strong>Thời gian khóa học:</strong> ' + data.data.start_date + ' - ' + data.data.end_date;
                    timeDisplay.style.display = 'block';
                } else {
                    timeDisplay.style.display = 'none';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                timeDisplay.style.display = 'none';
            });
        });
        
        // Trigger change nếu đã có giá trị được chọn
        if (courseSelect.value) {
            courseSelect.dispatchEvent(new Event('change'));
        }
    });
    </script>
    <?php
}

// add_action('wpcf7_mail_sent', 'cf7_send_to_telegram');

function cf7_send_to_telegram() {
    if (!class_exists('WPCF7_Submission')) return;

    $submission = WPCF7_Submission::get_instance();
    if (!$submission) return;

    $data = $submission->get_posted_data();
    
    // ✅ CHỈ gửi Telegram khi là form đăng ký CF7 (có field course-name và user-name)
    // KHÔNG gửi khi là form quản lý course (có field course_key, course_name, etc.)
    if (isset($data['course_key']) || isset($data['course_name']) || isset($data['cf7-course-key'])) {
        return; // Đây là form quản lý course, không phải form đăng ký CF7
    }
    
    // Kiểm tra xem có phải form đăng ký không (phải có course-name và user-name)
    $course_raw = $data['course-name'] ?? '';
    $user_name = $data['user-name'] ?? '';
    
    if (empty($course_raw) || empty($user_name)) {
        return; // Không phải form đăng ký CF7
    }
    
    // ✅ Telegram config
    $bot_token = '8546369954:AAH5cLLAbu9UWVhjN6k7I6f_JksplJakCno'; 
    $chat_id = '7262117677';
    
    // Xử lý nếu là array (CF7 đôi khi trả về array cho select)
    if (is_array($course_raw)) {
        $course_raw = !empty($course_raw) ? $course_raw[0] : '';
    }
    
    // ✅ Tách phần value (trước dấu :) từ format "value:Label" của CF7
    $course_key = sanitize_text_field($course_raw);
    if (strpos($course_key, ':') !== false) {
        $parts = explode(':', $course_key, 2);
        $course_key = $parts[0]; // Lấy phần trước dấu :
    }

    // ✅ LẤY DỮ LIỆU KHÓA HỌC TỪ DATABASE (NoSQL - JSON)
    global $wpdb;
    $table_courses = $wpdb->prefix . 'cf7_courses';
    
    $course_info = [
        'name' => null,
        'price' => 0,
        'teacher' => null,
        'duration' => '',
        'start_date' => '',
        'end_date' => ''
    ];
    
    if (!empty($course_key)) {
        $course_row = $wpdb->get_row($wpdb->prepare(
            "SELECT data FROM {$table_courses} WHERE course_key = %s",
            $course_key
        ));
        
        if ($course_row) {
            $course_data = json_decode($course_row->data, true);
            if ($course_data) {
                $course_info = [
                    'name' => $course_data['course_name'] ?? null,
                    'price' => floatval($course_data['price'] ?? 0),
                    'teacher' => $course_data['teacher'] ?? null,
                    'duration' => $course_data['duration'] ?? '',
                    'start_date' => $course_data['start_date'] ?? '',
                    'end_date' => $course_data['end_date'] ?? ''
                ];
            }
        }
    }

    // ✅ NoSQL values (schema-less, production ready)
    $values = [
        'user' => [
            'name'   => sanitize_text_field($data['your-name'] ?? ''),
            'email'  => sanitize_email($data['your-email'] ?? ''),
            'phone'  => sanitize_text_field($data['your-phone'] ?? ''),
            'note'   => sanitize_text_field($data['your-message'] ?? ''), 
        ],

        'course' => [
            'key'     => $course_key,
            'name'    => $course_info['name'],
            'price'   => $course_info['price'],
            'teacher' => $course_info['teacher'],
        ],

        // waiting (Chờ xử lý) | deposit (Cọc) | completed (Hoàn thành) | overdue (Trễ hạn)
        'order_status' => 'waiting', 

        'payment' => [
            'status'        => 'unpaid', // unpaid (Chưa thanh toán) | deposit (Cọc) | paid (Đã thanh toán) | refund (Hoàn trả) | cancel (Hủy)
            'deposit'       => 0,
            'deposit_at'    => null, // Sẽ update khi admin xác nhận "Cọc"
            'due_date'      => null, // ✅ THÊM FIELD NÀY VÀO PAYMENT
            'paid_amount'   => 0,
            'paid_at'       => null, 
            'payment_method'=> null,
        ],

        'status' => [
            'lead'   => 'new',
            'course' => 'waiting',
        ],

        'status_history' => [],

        'meta' => [
            'ip'          => $_SERVER['REMOTE_ADDR'] ?? '',
            'user_agent'  => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'source'      => 'cf7',
        ],

        'stats_meta' => [
            'year'  => date('Y'),
            'month' => date('m'),
            'week'  => date('W'),
            'day'   => date('Y-m-d'),
        ],

        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ];

    $table_name = $wpdb->prefix . 'cf7_leads';

    $wpdb->insert(
        $table_name,
        [
            'data'       => wp_json_encode($values, JSON_UNESCAPED_UNICODE),
            'created_at' => current_time('mysql'),
        ],
        ['%s', '%s']
    );    

    // ✅ Telegram notify
    $course_time_info = '';
    if (!empty($course_info['start_date']) && !empty($course_info['end_date'])) {
        $start_formatted = date('d/m/Y', strtotime($course_info['start_date']));
        $end_formatted = date('d/m/Y', strtotime($course_info['end_date']));
        $course_time_info = "\n📅 Thời gian: {$start_formatted} - {$end_formatted}";
    }
    
    $text =
        "📩 ĐƠN ĐĂNG KÝ MỚI\n"
        . "👤 Học viên: {$values['user']['name']}\n"
        . "📞 SĐT: {$values['user']['phone']}\n"
        . "📘 Khóa học: {$values['course']['name']}\n"
        . "💰 Học phí: " . number_format($values['course']['price']) . " VNĐ"
        . $course_time_info;

    wp_remote_post(
        "https://api.telegram.org/bot{$bot_token}/sendMessage",
        [
            'body' => [
                'chat_id' => $chat_id,
                'text'    => $text,
            ]
        ]
    );
}

/**
 * ✅ FIX: Ẩn menu "Quản Lý Khóa Học" nếu không phải admin
 * (Filter này đã được mở rộng trong student-ma.php, nhưng thêm vào đây để đảm bảo)
 */
add_filter('wp_get_nav_menu_items', 'cf7_filter_course_menu_for_admin_only', 10, 3);
function cf7_filter_course_menu_for_admin_only($items, $menu, $args) {
    // 1. Nếu ĐÃ đăng nhập VÀ CÓ quyền Admin (manage_options) -> Cho hiện menu bình thường
    if (is_user_logged_in() && current_user_can('manage_options')) {
        return $items;
    }

    // 2. Nếu KHÔNG phải Admin: Duyệt qua danh sách menu và xóa nút Quản Lý Khóa Học
    foreach ($items as $key => $item) {
        $title = $item->title ?? '';
        // Ẩn menu quản lý khóa học và các biến thể
        if ($title == 'Quản Lý Khóa Học' || 
            $title == 'Quản Lý' ||
            (stripos($title, 'Quản Lý') !== false && stripos($title, 'Khóa Học') !== false)) {
            unset($items[$key]);
        }
    }

    return $items;
}