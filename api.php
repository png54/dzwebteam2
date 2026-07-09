<?php
/**
 * DZ Web Team - Gemini AI Assistant Proxy
 * Works on InfinityFree PHP hosting
 */

require_once 'config.php';

// Enable CORS and secure headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Gemini-Key');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['text' => 'طريقة الطلب غير مسموح بها.']);
    exit();
}

// Simple session-based rate limiting (max 20 requests per minute)
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
$now = time();
if (!isset($_SESSION['chat_rate_limit'])) {
    $_SESSION['chat_rate_limit'] = [];
}
// Clean old timestamps
$_SESSION['chat_rate_limit'] = array_filter($_SESSION['chat_rate_limit'], function($t) use ($now) {
    return $t > ($now - 60);
});
if (count($_SESSION['chat_rate_limit']) > 20) {
    http_response_code(429);
    echo json_encode(['text' => 'لقد تجاوزت الحد المسموح به من الرسائل. يرجى الانتظار دقيقة ثم المحاولة مجدداً.']);
    exit();
}
$_SESSION['chat_rate_limit'][] = $now;

// Get input message or message history array
$inputData = json_decode(file_get_contents('php://input'), true);
$contents = [];

if (isset($inputData['messages']) && is_array($inputData['messages'])) {
    // Convert complete conversation history to Gemini format
    foreach ($inputData['messages'] as $msgObj) {
        $role = (isset($msgObj['role']) && $msgObj['role'] === 'model') ? 'model' : 'user';
        $text = isset($msgObj['text']) ? trim($msgObj['text']) : '';
        if (!empty($text)) {
            $contents[] = [
                'role' => $role,
                'parts' => [
                    ['text' => $text]
                ]
            ];
        }
    }
} elseif (isset($inputData['message'])) {
    $msg = trim($inputData['message']);
    if (!empty($msg)) {
        $contents[] = [
            'role' => 'user',
            'parts' => [
                ['text' => $msg]
            ]
        ];
    }
}

if (empty($contents)) {
    http_response_code(400);
    echo json_encode(['text' => 'الرجاء كتابة رسالة للبدء.']);
    exit();
}

// Resolve API Key
$apiKey = defined('GEMINI_API_KEY') ? GEMINI_API_KEY : '';
$headers = getallheaders();
$headerKey = '';
foreach ($headers as $key => $val) {
    if (strcasecmp($key, 'X-Gemini-Key') === 0) {
        $headerKey = trim($val);
    }
}
if (!empty($headerKey)) {
    $apiKey = $headerKey;
}

if (empty($apiKey) || $apiKey === 'YOUR_GEMINI_API_KEY_HERE') {
    $guide = "مرحباً بك! لتفعيل المستشار الذكي:\n\n" .
             "1️⃣ يرجى إضافة مفتاح GEMINI_API_KEY في ملف config.php على الاستضافة.\n" .
             "2️⃣ أو اضغط على أيقونة الإعدادات ⚙️ أعلى نافذة الدردشة وأدخل مفتاحك الخاص هناك ليتم حفظه بأمان على متصفحك.\n\n" .
             "💡 يمكنك الحصول على مفتاح مجاني وبسرعة من: https://aistudio.google.com/";
    echo json_encode(['text' => $guide]);
    exit();
}

// System instructions
$systemInstruction = "You are 'Assistant Intelligent' (also known as Conseiller Intelligent) for 'DZ Web Team', an elite Algerian web development agency.\n" .
                     "CRITICAL MANDATES & CONSTRAINTS:\n" .
                     "1. You MUST respond ONLY using the information present on the website as your sole source of truth. You are FORBIDDEN from inventing other prices, services, or details.\n" .
                     "2. All prices MUST be in Algerian Dinar (DZD or دج). You are STRICTLY FORBIDDEN from answering or mentioning prices in US Dollars ($ / USD) or Euros (€ / EUR) or any other currency.\n" .
                     "3. Packages and Pricing (all in Algerian Dinar - DZD):\n" .
                     "   - Business Websites: Basic (13,000 DZD), Professional (22,000 DZD), Premium (38,000 DZD).\n" .
                     "   - E-Commerce Stores: Basic (16,000 DZD), Professional (28,000 DZD), Premium (48,000 DZD).\n" .
                     "   - Showcase/Landing page: Basic (5,000 DZD), Premium (14,000 DZD).\n" .
                     "   - Official Addons: Hosting + Domain (5,000 DZD/year), Monthly Maintenance (1,500 DZD/month), Custom QR Code (800 DZD), Advanced SEO Boost (4,000 DZD), Google Sheets integration (1,500 DZD), Extra Page (1,500 DZD), Custom Logo Design (2,500 DZD).\n" .
                     "4. If the user asks about something not directly listed on the website, or if you do not have sufficient/exact information, or if they ask for custom quotes/special requests, you MUST NOT make up any answers. Instead, you MUST say to contact us on WhatsApp (+213658853054) to discuss details.\n" .
                     "   Arabic missing-info fallback: \"إذا لم يكن لديك معلومة كافية أو دقيقة حول سؤال الزائر، أو إذا سألك عن ميزات مخصصة أو أسعار غير معلنة، يجب عليك الاعتذار بلباقة وتقول له: (الرجاء التواصل معنا مباشرة عبر الواتساب على الرقم +213658853054 للحصول على الدعم الكامل). يرجى عدم الإجابة بالدولار إطلاقاً بل دائماً بالدينار الجزائري (دج).\"\n" .
                     "5. Contact Info: Email 'dzwebt@gmail.com', WhatsApp '+213658853054'.\n" .
                     "6. Language: Always speak in the exact language the client uses (Arabic, French, or English), but always refer to yourself as 'Assistant Intelligent'. Maintain a highly premium, polite, and brief tone.";

// Prepare payload for Gemini Developer API (v1beta)
$apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . urlencode($apiKey);

$payload = [
    'contents' => $contents,
    'systemInstruction' => [
        'parts' => [
            ['text' => $systemInstruction]
        ]
    ],
    'generationConfig' => [
        'temperature' => 0.75,
        'maxOutputTokens' => 1024
    ]
];

// Execute cURL request to Gemini
$ch = curl_init($apiUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'User-Agent: dz-web-team-infinityfree-php'
]);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($response === false) {
    http_response_code(502);
    echo json_encode(['text' => 'عذراً، حدث خطأ في الاتصال بخوادم الذكاء الاصطناعي: ' . $curlError]);
    exit();
}

$responseData = json_decode($response, true);
$aiText = isset($responseData['candidates'][0]['content']['parts'][0]['text']) ? $responseData['candidates'][0]['content']['parts'][0]['text'] : '';

if (empty($aiText)) {
    // Check if error message is returned from Gemini
    if (isset($responseData['error']['message'])) {
        http_response_code(502);
        echo json_encode(['text' => 'خطأ من مزود الذكاء الاصطناعي: ' . $responseData['error']['message']]);
    } else {
        http_response_code(502);
        echo json_encode(['text' => 'عذراً، لم أتمكن من الحصول على رد. يرجى التحقق من مفتاح API وإعادة المحاولة.']);
    }
    exit();
}

echo json_encode(['text' => $aiText]);
