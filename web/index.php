<?php
// Configuration from .env is handled automatically by Docker Compose
$db_host = 'db';
// Get environment variables for database credentials
$db_user = getenv('MYSQL_USER');
$db_pass = getenv('MYSQL_PASSWORD');
$db_name = getenv('MYSQL_DATABASE');

// --- 1. Database Connection and Schema Check ---
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    // If connection fails, log the error and stop execution gracefully (without using alert())
    error_log("Database connection failed: " . $conn->connect_error);
    die('<div class="p-6 text-red-700 bg-red-100 rounded-lg">Error: Could not connect to the database. Check Docker Compose logs for the "db" service.</div>');
}

// Self-healing schema migration: Create the 'tasks' table if it doesn't exist.
$sql_create_table = "
CREATE TABLE IF NOT EXISTS tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    url VARCHAR(255) NOT NULL UNIQUE, /* Added UNIQUE constraint for extra safety */
    frequency_minutes INT NOT NULL,
    last_run BIGINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);";

// Attempt to create the table.
if (!$conn->query($sql_create_table)) {
    error_log("Failed to ensure tasks table exists: " . $conn->error);
}

// --- 2. Handle Form Submission ---
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $url = $conn->real_escape_string($_POST['url']);
    $frequency = (int)$_POST['frequency'];

    // Basic validation
    if (!filter_var($url, FILTER_VALIDATE_URL) || $frequency <= 0) {
        $message = '<p class="text-red-500 font-semibold">Error: Please enter a valid URL and a frequency greater than 0 minutes.</p>';
    } else {
        // --- DUPLICATE CHECK LOGIC ---
        $check_stmt = $conn->prepare("SELECT COUNT(*) FROM tasks WHERE url = ?");
        $check_stmt->bind_param("s", $url);
        $check_stmt->execute();
        $check_stmt->bind_result($count);
        $check_stmt->fetch();
        $check_stmt->close();

        if ($count > 0) {
            // Task already exists, reject insertion.
            $message = '<p class="text-yellow-600 font-semibold">Warning: This URL is already scheduled. Duplicate tasks are not allowed.</p>';
        } else {
            // No duplicate found, proceed with insertion.
            $stmt = $conn->prepare("INSERT INTO tasks (url, frequency_minutes) VALUES (?, ?)");
            $stmt->bind_param("si", $url, $frequency);

            if ($stmt->execute()) {
                $message = '<p class="text-green-500 font-semibold">Success! Task added to the schedule.</p>';
            } else {
                $message = '<p class="text-red-500 font-semibold">Error adding task: ' . $stmt->error . '</p>';
            }
            $stmt->close();
        }
    }
}

// --- 3. Retrieve Tasks for Display ---
$tasks = [];
$result = $conn->query("SELECT id, url, frequency_minutes, last_run, created_at FROM tasks ORDER BY created_at DESC");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $tasks[] = $row;
    }
    $result->free();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Docker Cron Task Scheduler</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f3f4f6;
        }
        /* Style for truncated URL display */
        .truncate-url {
            display: block;
            max-width: 300px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
    </style>
</head>
<body class="p-4 md:p-10">

    <div class="max-w-4xl mx-auto bg-white shadow-2xl rounded-xl p-6 md:p-8">
        <h1 class="text-3xl font-extrabold text-gray-900 mb-2 border-b-2 pb-2">Docker Task Scheduler</h1>
        <p class="text-gray-500 mb-6">A three-tier application demonstrating background task scheduling using Docker Cron.</p>

        <!-- Task Submission Form -->
        <div class="bg-indigo-50 p-6 rounded-lg mb-8 border border-indigo-300 shadow-inner">
            <h2 class="text-xl font-bold text-indigo-800 mb-4">Schedule a New Task</h2>
            <?php echo $message; ?>
            <form method="POST" class="space-y-4">
                <div>
                    <label for="url" class="block text-sm font-medium text-gray-700">Target URL (e.g., https://example.com/api/heartbeat)</label>
                    <input type="url" id="url" name="url" required placeholder="https://..."
                           class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition duration-150">
                </div>
                <div>
                    <label for="frequency" class="block text-sm font-medium text-gray-700">Frequency (Minutes)</label>
                    <input type="number" id="frequency" name="frequency" required min="1" value="5"
                           class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-3 focus:ring-indigo-500 focus:border-indigo-500 transition duration-150">
                </div>
                <button type="submit"
                        class="w-full py-3 px-4 border border-transparent rounded-lg shadow-md text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-offset-2 focus:ring-indigo-500 transition duration-200 transform hover:scale-[1.01]">
                    Add Task to Schedule
                </button>
            </form>
        </div>

        <!-- Scheduled Tasks List -->
        <h2 class="text-2xl font-bold text-gray-800 mb-4">Currently Scheduled Tasks (<?= count($tasks) ?>)</h2>
        <?php if (empty($tasks)): ?>
            <p class="text-gray-500 italic p-4 bg-gray-50 rounded-lg border">No tasks are currently scheduled. Add one above!</p>
        <?php else: ?>
            <div class="overflow-x-auto shadow-xl rounded-lg border border-gray-200">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Target URL</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Frequency</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-600 uppercase tracking-wider">Last Run</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($tasks as $task): ?>
                        <tr class="hover:bg-indigo-50 transition duration-150">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                <span class="truncate-url" title="<?= htmlspecialchars($task['url']) ?>">
                                    <?= htmlspecialchars($task['url']) ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700 font-mono">
                                <?= $task['frequency_minutes'] ?> min
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php
                                $last_run_timestamp = (int)$task['last_run'];
                                if ($last_run_timestamp > 0) {
                                    echo date('Y-m-d H:i:s T', $last_run_timestamp);
                                } else {
                                    echo '<span class="text-red-500 font-medium">Never run</span>';
                                }
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p class="mt-6 text-sm text-gray-600">
                The **Worker** service is checking for due tasks every minute. To monitor its activity:
                <code class="bg-gray-100 p-1 rounded-md text-gray-700 font-mono text-xs block mt-2">docker compose logs -f worker</code>
            </p>

        <?php endif; ?>
    </div>

</body>
</html>
