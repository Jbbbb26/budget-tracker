    <?php
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'student_budget');


    define('OPENROUTER_API_KEY', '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'); // paste your NEW key after revoking the exposed one
    function getDB() {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            http_response_code(500);
            die(json_encode(['error' => 'Database connection failed: ' . $conn->connect_error]));
        }
        $conn->set_charset('utf8mb4');
        return $conn;
    }

    session_start();

    function requireLogin() {
        if (!isset($_SESSION['user_id'])) {
            http_response_code(401);
            die(json_encode(['error' => 'Not logged in']));
        }
        return $_SESSION['user_id'];
    }

    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
    header('Access-Control-Allow-Headers: Content-Type');
    ?>
