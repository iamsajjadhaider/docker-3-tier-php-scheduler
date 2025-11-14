
<?php
// This script is executed by the Cron Daemon inside the 'worker' container every minute.

// --- Configuration and Environment Setup ---
// When run by Cron, environment variables are often in $_SERVER, not getenv().
$db_host = 'db';
$db_user = $_SERVER['MYSQL_USER'] ?? 'scheduler_user';
$db_pass = $_SERVER['MYSQL_PASSWORD'] ?? 'YOUR_DB_PASSWORD';
$db_name = $_SERVER['MYSQL_DATABASE'] ?? 'scheduler_db';

$log_file = __DIR__ . '/worker_log.txt';

// Function to log actions to a file and stdout/stderr for Docker logs
function log_message($message) {
    global $log_file;
    $time = date('Y-m-d H:i:s T');
    $log_entry = "[$time] WORKER: $message\n";

    // Write to the mounted log file
    @file_put_contents($log_file, $log_entry, FILE_APPEND);

    // Also output to console/stdout so it appears in 'docker compose logs worker'
    echo $log_entry;
}

log_message("Worker starting execution cycle.");

// --- 1. Database Connection ---
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    log_message("Database connection failed: " . $conn->connect_error);
    exit(1);
}

// --- 2. Find Due Tasks ---
$current_time = time(); // Current UNIX timestamp in seconds

// Query to find tasks where:
// 1. The task has never run (last_run = 0)
// OR
// 2. The task's next due time (last_run + frequency_minutes * 60) is less than or equal to the current time.
$sql_due_tasks = "
SELECT id, url, frequency_minutes, last_run
FROM tasks
WHERE last_run = 0 OR (last_run + frequency_minutes * 60) <= ?
ORDER BY last_run ASC
";

$stmt = $conn->prepare($sql_due_tasks);
$stmt->bind_param("i", $current_time);
$stmt->execute();
$result = $stmt->get_result();

$tasks_to_run = [];
while ($row = $result->fetch_assoc()) {
    $tasks_to_run[] = $row;
}
$stmt->close();

log_message("Found " . count($tasks_to_run) . " tasks due for execution.");

// --- 3. Execute Tasks ---
foreach ($tasks_to_run as $task) {
    $task_id = $task['id'];
    $url = $task['url'];
    $freq = $task['frequency_minutes'];
    $start_time = microtime(true);
    $new_last_run = time(); // Record the time *before* the request for accuracy

    log_message("Executing Task #$task_id (Frequency: $freq min) for URL: $url");

    // Initialize cURL session
    $ch = curl_init($url);

    // Set cURL options for robustness
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); // Return the response as a string
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);         // Set a 5-second timeout
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);  // Set a 3-second connection timeout
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Skip SSL verification for simplicity in development

    // Execute the request
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    $execution_time = round((microtime(true) - $start_time) * 1000); // ms

    // Check for success (2xx HTTP status codes)
    if ($response !== FALSE && $http_code >= 200 && $http_code < 300) {
        // Successful execution (HTTP 200-299)

        // Update the task's last_run timestamp upon success
        $sql_update = "UPDATE tasks SET last_run = ? WHERE id = ?";
        $update_stmt = $conn->prepare($sql_update);
        $update_stmt->bind_param("ii", $new_last_run, $task_id);

        if ($update_stmt->execute()) {
            log_message("Task #$task_id SUCCESS (HTTP $http_code). DB updated. Time: {$execution_time}ms");
        } else {
            log_message("Task #$task_id SUCCESS (HTTP $http_code) but FAILED to update DB: " . $conn->error);
        }
        $update_stmt->close();

    } else {
        // Execution failed (Timeout, connection error, or non-2xx status)
        $error_detail = $curl_error ? "cURL Error: $curl_error" : "HTTP Status: $http_code";
        log_message("Task #$task_id FAILED. $error_detail. Time: {$execution_time}ms");
        // We do NOT update last_run on failure. This ensures the task is immediately re-queued
        // for the next minute's run attempt until it succeeds.
    }
}

$conn->close();
log_message("Worker finished execution cycle.");
?>
