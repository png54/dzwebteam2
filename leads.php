<?php
/**
 * DZ Web Team - Leads Database & Notification Service
 * Handles POST (submissions), GET (list), and PATCH (update status) on InfinityFree
 */

require_once 'config.php';

// Enable CORS and headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, PATCH, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

// Secure the private directory where leads are stored
$privateDir = __DIR__ . '/private';
if (!file_exists($privateDir)) {
    mkdir($privateDir, 0755, true);
    // Create .htaccess inside the private directory to completely block direct web access to the leads database!
    file_put_contents($privateDir . '/.htaccess', "Deny from all\n");
}

$leadsFilePath = LEADS_FILE_PATH;
if (!file_exists($leadsFilePath)) {
    file_put_contents($leadsFilePath, json_encode([]));
}

// Read existing leads
function getLeads() {
    global $leadsFilePath;
    $content = file_get_contents($leadsFilePath);
    $leads = json_decode($content, true);
    return is_array($leads) ? $leads : [];
}

// Save leads
function saveLeads($leads) {
    global $leadsFilePath;
    return file_put_contents($leadsFilePath, json_encode($leads, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    // 1. Submit a new lead
    $inputData = json_decode(file_get_contents('php://input'), true);
    if (!$inputData) {
        $inputData = $_POST;
    }

    $leadId = uniqid('lead_', true);
    $lead = [
        'id' => $leadId,
        'fullName' => isset($inputData['fullName']) ? trim($inputData['fullName']) : 'N/A',
        'companyName' => isset($inputData['companyName']) ? trim($inputData['companyName']) : 'N/A',
        'email' => isset($inputData['email']) ? trim($inputData['email']) : 'N/A',
        'phoneNumber' => isset($inputData['phoneNumber']) ? trim($inputData['phoneNumber']) : 'N/A',
        'country' => isset($inputData['country']) ? trim($inputData['country']) : 'N/A',
        'city' => isset($inputData['city']) ? trim($inputData['city']) : 'N/A',
        'projectType' => isset($inputData['projectType']) ? trim($inputData['projectType']) : 'N/A',
        'budgetRange' => isset($inputData['budgetRange']) ? trim($inputData['budgetRange']) : 'N/A',
        'timeline' => isset($inputData['timeline']) ? trim($inputData['timeline']) : 'N/A',
        'description' => isset($inputData['description']) ? trim($inputData['description']) : 'N/A',
        'preferredLanguage' => isset($inputData['preferredLanguage']) ? trim($inputData['preferredLanguage']) : 'ar',
        'source' => isset($inputData['source']) ? trim($inputData['source']) : 'Direct Contact Form',
        'status' => 'pending',
        'createdAt' => date('c') // ISO 8601 date
    ];

    // Append to list
    $leads = getLeads();
    array_unshift($leads, $lead); // Put new lead at the top
    saveLeads($leads);

    // 2. Email Notification (if enabled)
    if (defined('ENABLE_EMAIL_NOTIFICATIONS') && ENABLE_EMAIL_NOTIFICATIONS && defined('ADMIN_EMAIL') && !empty(ADMIN_EMAIL)) {
        $to = ADMIN_EMAIL;
        $subject = "✨ New Lead Received: " . $lead['fullName'] . " - " . $lead['projectType'];
        
        $message = "
        <html>
        <head>
            <title>New Lead - DZ Web Team</title>
        </head>
        <body style='font-family: sans-serif; color: #1e293b; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <div style='background: linear-gradient(135deg, #0f172a, #1e293b); color: #ffffff; padding: 25px; border-radius: 12px 12px 0 0;'>
                <h2 style='margin: 0;'>🚀 New Project Lead</h2>
                <p style='margin: 5px 0 0 0; color: #cbd5e1;'>DZ Web Team Interactive Dashboard</p>
            </div>
            <div style='border: 1px solid #e2e8f0; border-top: none; padding: 25px; border-radius: 0 0 12px 12px; background: #ffffff;'>
                <table style='width: 100%; border-collapse: collapse;'>
                    <tr>
                        <td style='padding: 8px 0; font-weight: bold; width: 150px; border-bottom: 1px solid #f1f5f9;'>Full Name:</td>
                        <td style='padding: 8px 0; border-bottom: 1px solid #f1f5f9;'>" . htmlspecialchars($lead['fullName']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 0; font-weight: bold; border-bottom: 1px solid #f1f5f9;'>Company:</td>
                        <td style='padding: 8px 0; border-bottom: 1px solid #f1f5f9;'>" . htmlspecialchars($lead['companyName']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 0; font-weight: bold; border-bottom: 1px solid #f1f5f9;'>Email:</td>
                        <td style='padding: 8px 0; border-bottom: 1px solid #f1f5f9;'><a href='mailto:" . htmlspecialchars($lead['email']) . "'>" . htmlspecialchars($lead['email']) . "</a></td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 0; font-weight: bold; border-bottom: 1px solid #f1f5f9;'>Phone:</td>
                        <td style='padding: 8px 0; border-bottom: 1px solid #f1f5f9;'><a href='tel:" . htmlspecialchars($lead['phoneNumber']) . "'>" . htmlspecialchars($lead['phoneNumber']) . "</a></td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 0; font-weight: bold; border-bottom: 1px solid #f1f5f9;'>Location:</td>
                        <td style='padding: 8px 0; border-bottom: 1px solid #f1f5f9;'>" . htmlspecialchars($lead['city']) . ", " . htmlspecialchars($lead['country']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 0; font-weight: bold; border-bottom: 1px solid #f1f5f9;'>Project Type:</td>
                        <td style='padding: 8px 0; border-bottom: 1px solid #f1f5f9;'><span style='background: #eff6ff; color: #1e40af; padding: 4px 8px; border-radius: 6px; font-size: 13px; font-weight: bold;'>" . htmlspecialchars($lead['projectType']) . "</span></td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 0; font-weight: bold; border-bottom: 1px solid #f1f5f9;'>Budget Range:</td>
                        <td style='padding: 8px 0; border-bottom: 1px solid #f1f5f9; font-weight: bold; color: #10b981;'>" . htmlspecialchars($lead['budgetRange']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 0; font-weight: bold; border-bottom: 1px solid #f1f5f9;'>Timeline:</td>
                        <td style='padding: 8px 0; border-bottom: 1px solid #f1f5f9;'>" . htmlspecialchars($lead['timeline']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 12px 0 6px 0; font-weight: bold;'>Project Brief:</td>
                        <td></td>
                    </tr>
                </table>
                <div style='background: #f8fafc; border: 1px solid #e2e8f0; padding: 15px; border-radius: 8px; margin-top: 5px; font-style: italic;'>
                    " . nl2br(htmlspecialchars($lead['description'])) . "
                </div>
                <div style='margin-top: 25px; text-align: center;'>
                    <a href='https://" . $_SERVER['HTTP_HOST'] . "/dashboard' style='background: #2563eb; color: #ffffff; padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: bold; display: inline-block;'>Open Admin Dashboard</a>
                </div>
            </div>
            <p style='text-align: center; color: #94a3b8; font-size: 11px; margin-top: 20px;'>Generated automatically by DZ Web Team on " . date('Y-m-d H:i:s') . "</p>
        </body>
        </html>";

        // To send HTML mail, the Content-type header must be set
        $headers  = 'MIME-Version: 1.0' . "\r\n";
        $headers .= 'Content-type: text/html; charset=utf-8' . "\r\n";
        $headers .= 'From: DZ Web Team <no-reply@' . $_SERVER['HTTP_HOST'] . '>' . "\r\n";

        @mail($to, $subject, $message, $headers);
    }

    http_response_code(201);
    echo json_encode(['lead' => $lead]);
    exit();
} 

elseif ($method === 'GET') {
    // 2. Fetch all leads
    $leads = getLeads();
    echo json_encode($leads);
    exit();
} 

elseif ($method === 'PATCH') {
    // 3. Update lead status (e.g., mark completed)
    $inputData = json_decode(file_get_contents('php://input'), true);
    
    // Resolve lead ID from path (if using rewrites) or query param
    $leadId = '';
    if (isset($_GET['id'])) {
        $leadId = $_GET['id'];
    } else {
        // Fallback: parse URL path info
        $pathInfo = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '');
        if (preg_match('/leads\/([^\/]+)/', $pathInfo, $matches)) {
            $leadId = $matches[1];
        }
    }

    if (empty($leadId)) {
        http_response_code(400);
        echo json_encode(['error' => 'Lead ID is required']);
        exit();
    }

    $status = isset($inputData['status']) ? trim($inputData['status']) : '';
    if (empty($status)) {
        http_response_code(400);
        echo json_encode(['error' => 'Status is required']);
        exit();
    }

    $leads = getLeads();
    $found = false;
    $updatedLead = null;

    foreach ($leads as &$l) {
        if ($l['id'] === $leadId) {
            $l['status'] = $status;
            $updatedLead = $l;
            $found = true;
            break;
        }
    }

    if (!$found) {
        http_response_code(404);
        echo json_encode(['error' => 'Lead not found']);
        exit();
    }

    saveLeads($leads);
    echo json_encode(['lead' => $updatedLead]);
    exit();
} 

else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit();
}
