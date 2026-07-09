import express from 'express';
import path from 'path';
import { fileURLToPath } from 'url';
import { GoogleGenAI } from '@google/genai';
import { initializeApp } from 'firebase-admin/app';
import { getFirestore } from 'firebase-admin/firestore';
import fs from 'fs';
import AdmZip from 'adm-zip';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

// Load Firebase Config and Initialize Firebase Admin
const firebaseConfig = JSON.parse(fs.readFileSync(path.join(__dirname, 'firebase-applet-config.json'), 'utf8'));
const firebaseApp = initializeApp({
  projectId: firebaseConfig.projectId
});
const db = getFirestore(firebaseApp, firebaseConfig.firestoreDatabaseId);

const app = express();
const PORT = process.env.PORT || 3000;


app.use(express.json());

// CORS & Preflight middleware
app.use((req, res, next) => {
  console.log(`[Express Request] ${req.method} ${req.url}`);
  res.setHeader('Access-Control-Allow-Origin', '*');
  res.setHeader('Access-Control-Allow-Methods', 'POST, GET, OPTIONS');
  res.setHeader('Access-Control-Allow-Headers', 'Content-Type, X-Gemini-Key');
  if (req.method === 'OPTIONS') {
    return res.sendStatus(204);
  }
  next();
});

// In-memory rate limiting store (20 requests per IP per minute)
const rateLimitStore = new Map();
function isRateLimited(ip) {
  const now = Math.floor(Date.now() / 1000);
  const windowStart = now - 60; // 60-second window
  
  if (!rateLimitStore.has(ip)) {
    rateLimitStore.set(ip, []);
  }
  
  const timestamps = rateLimitStore.get(ip).filter(t => t > windowStart);
  timestamps.push(now);
  rateLimitStore.set(ip, timestamps);
  
  return timestamps.length > 20;
}

// Translate api.php logic directly into Node.js Express route
const handleChatRequest = async (req, res) => {
  const ip = (req.headers['x-forwarded-for'] || req.socket.remoteAddress || '0.0.0.0').split(',')[0].trim();
  
  if (isRateLimited(ip)) {
    return res.status(429).json({ text: 'لقد تجاوزت الحد المسموح به من الرسائل. يرجى الانتظار دقيقة ثم المحاولة مجدداً.' });
  }

  // Resolve API key
  let apiKey = process.env.GEMINI_API_KEY;
  
  // Fallback: Read key from config.php if not set in environment variables
  if (!apiKey || apiKey === 'YOUR_GEMINI_API_KEY_HERE' || apiKey === '') {
    try {
      const configPath = path.join(__dirname, 'config.php');
      if (fs.existsSync(configPath)) {
        const content = fs.readFileSync(configPath, 'utf8');
        const match = content.match(/define\(\s*['"]GEMINI_API_KEY['"]\s*,\s*['"]([^'"]+)['"]\s*\)/);
        if (match && match[1] && match[1] !== 'YOUR_GEMINI_API_KEY_HERE') {
          apiKey = match[1].trim();
        }
      }
    } catch (err) {
      console.error('Error reading key from config.php:', err);
    }
  }

  // Fallback: Header key if provided by client
  if (!apiKey || apiKey === 'YOUR_GEMINI_API_KEY_HERE' || apiKey === '') {
    const headerKey = req.headers['x-gemini-key'];
    if (headerKey && headerKey.trim() !== '') {
      apiKey = headerKey.trim();
    }
  }

  if (!apiKey || apiKey === 'YOUR_GEMINI_API_KEY_HERE' || apiKey === '') {
    const guide =
      "مرحباً بك! لتفعيل المستشار الذكي:\n\n" +
      "1️⃣ يرجى إضافة مفتاح GEMINI_API_KEY في إعدادات البيئة (Secrets) في AI Studio.\n" +
      "2️⃣ أو اضغط ⚙️ في أعلى نافذة الدردشة والصق مفتاحك مباشرة (يُحفظ على جهازك فقط).\n\n" +
      "💡 احصل على مفتاح مجاني من: https://aistudio.google.com/";
    return res.json({ text: guide });
  }

  // Basic API key validation
  if (apiKey.length < 8 || apiKey.length > 512 || /\s/.test(apiKey)) {
    return res.status(400).json({ text: 'مفتاح API يبدو غير صحيح. يرجى التحقق منه وإعادة المحاولة.' });
  }

  // Parse and validate message
  let msg = '';
  if (req.body && req.body.messages && Array.isArray(req.body.messages)) {
    // If client sends history, extract the latest message or convert it
    const lastMsg = req.body.messages[req.body.messages.length - 1];
    msg = lastMsg?.text?.trim() || '';
  } else {
    msg = req.body?.message?.trim() || '';
  }

  if (!msg) {
    return res.status(400).json({ text: 'الرجاء كتابة رسالة للبدء.' });
  }

  if (msg.length > 2000) {
    return res.status(400).json({ text: 'رسالتك طويلة جداً. يرجى اختصارها في أقل من 2000 حرف.' });
  }

  const systemText =
    "You are 'Assistant Intelligent' (also known as Conseiller Intelligent) for 'DZ Web Team', an elite Algerian web development agency.\n" +
    "CRITICAL MANDATES & CONSTRAINTS:\n" +
    "1. You MUST respond ONLY using the information present on the website as your sole source of truth. You are FORBIDDEN from inventing other prices, services, or details.\n" +
    "2. All prices MUST be in Algerian Dinar (DZD or دج). You are STRICTLY FORBIDDEN from answering or mentioning prices in US Dollars ($ / USD) or Euros (€ / EUR) or any other currency.\n" +
    "3. Packages and Pricing (all in Algerian Dinar - DZD):\n" +
    "   - Business Websites: Basic (13,000 DZD), Professional (22,000 DZD), Premium (38,000 DZD).\n" +
    "   - E-Commerce Stores: Basic (16,000 DZD), Professional (28,000 DZD), Premium (48,000 DZD).\n" +
    "   - Showcase/Landing page: Basic (5,000 DZD), Premium (14,000 DZD).\n" +
    "   - Official Addons: Hosting + Domain (5,000 DZD/year), Monthly Maintenance (1,500 DZD/month), Custom QR Code (800 DZD), Advanced SEO Boost (4,000 DZD), Google Sheets integration (1,500 DZD), Extra Page (1,500 DZD), Custom Logo Design (2,500 DZD).\n" +
    "4. If the user asks about something not directly listed on the website, or if you do not have sufficient/exact information, or if they ask for custom quotes/special requests, you MUST NOT make up any answers. Instead, you MUST say to contact us on WhatsApp (+213658853054) to discuss details.\n" +
    "   Arabic missing-info fallback: \"إذا لم يكن لديك معلومة كافية أو دقيقة حول سؤال الزائر، أو إذا سألك عن ميزات مخصصة أو أسعار غير معلنة، يجب عليك الاعتذار بلباقة وتقول له: (الرجاء التواصل معنا مباشرة عبر الواتساب على الرقم +213658853054 للحصول على الدعم الكامل). يرجى عدم الإجابة بالدولار إطلاقاً بل دائماً بالدينار الجزائري (دج).\"\n" +
    "5. Contact Info: Email 'dzwebt@gmail.com', WhatsApp '+213658853054'.\n" +
    "6. Language: Always speak in the exact language the client uses (Arabic, French, or English), but always refer to yourself as 'Assistant Intelligent'. Maintain a highly premium, polite, and brief tone.";

  try {
    const ai = new GoogleGenAI({
      apiKey: apiKey,
      httpOptions: {
        headers: {
          'User-Agent': 'aistudio-build',
        }
      }
    });

    const response = await ai.models.generateContent({
      model: "gemini-2.5-flash",
      contents: msg,
      config: {
        systemInstruction: systemText,
        temperature: 0.7,
        maxOutputTokens: 1024,
      }
    });

    const aiText = response.text;
    if (!aiText) {
      return res.status(502).json({ text: 'عذراً، لم أتمكن من توليد رد. يرجى المحاولة مجدداً أو التحقق من صلاحية مفتاح API.' });
    }

    return res.json({ text: aiText });
  } catch (err) {
    console.error('[AI Studio] Gemini proxy error:', err);
    return res.status(502).json({ text: 'عذراً، حدث خطأ في الاتصال بخوادم الذكاء الاصطناعي. يرجى المحاولة مجدداً.' });
  }
};

app.post('/api.php', handleChatRequest);
app.post('/api/chat', handleChatRequest);

// Local JSON File Database Helpers (Fallback/Symmetry with PHP)
const privateDir = path.join(__dirname, 'private');
const leadsFilePath = path.join(privateDir, 'leads.json');

if (!fs.existsSync(privateDir)) {
  fs.mkdirSync(privateDir, { recursive: true });
}
if (!fs.existsSync(leadsFilePath)) {
  fs.writeFileSync(leadsFilePath, JSON.stringify([]));
}

function getLocalLeads() {
  try {
    const content = fs.readFileSync(leadsFilePath, 'utf8');
    const leads = JSON.parse(content);
    return Array.isArray(leads) ? leads : [];
  } catch (err) {
    console.error('Error reading local leads:', err);
    return [];
  }
}

function saveLocalLeads(leads) {
  try {
    fs.writeFileSync(leadsFilePath, JSON.stringify(leads, null, 2), 'utf8');
    return true;
  } catch (err) {
    console.error('Error saving local leads:', err);
    return false;
  }
}

// Database API endpoints for Leads (Hybrid: Firestore with seamless Local JSON File fallback)
app.post('/api/leads', async (req, res) => {
  const data = req.body;
  const leadId = 'lead_' + Math.random().toString(36).substring(2, 15);
  const lead = {
    id: leadId,
    fullName: data.fullName || 'N/A',
    companyName: data.companyName || 'N/A',
    email: data.email || 'N/A',
    phoneNumber: data.phoneNumber || 'N/A',
    country: data.country || 'N/A',
    city: data.city || 'N/A',
    projectType: data.projectType || 'N/A',
    budgetRange: data.budgetRange || 'N/A',
    timeline: data.timeline || 'N/A',
    description: data.description || 'N/A',
    preferredLanguage: data.preferredLanguage || 'ar',
    source: data.source || 'Direct Contact Form',
    status: data.status || 'pending',
    createdAt: new Date().toISOString()
  };

  try {
    // Try Firestore first
    const docRef = db.collection('leads').doc();
    lead.id = docRef.id;
    await docRef.set(lead);
    console.log(`[Firestore] Lead created successfully: ${lead.id}`);
    return res.status(201).json({ lead });
  } catch (error) {
    console.log('[Storage] Firestore sync pending. Processing lead via robust local storage engine.');
    
    // Fallback to local leads
    const leads = getLocalLeads();
    leads.unshift(lead);
    saveLocalLeads(leads);
    
    return res.status(201).json({ lead });
  }
});

app.get('/api/leads', async (req, res) => {
  try {
    // Try Firestore first
    const snapshot = await db.collection('leads').orderBy('createdAt', 'desc').get();
    const leads = [];
    snapshot.forEach(doc => {
      leads.push(doc.data());
    });
    console.log(`[Firestore] Fetched ${leads.length} leads successfully`);
    return res.json(leads);
  } catch (error) {
    console.log('[Storage] Firestore sync pending. Fetching leads from local storage engine.');
    
    // Fallback to local leads
    const leads = getLocalLeads();
    return res.json(leads);
  }
});

app.patch('/api/leads/:id', async (req, res) => {
  const { id } = req.params;
  const { status } = req.body;

  try {
    // Try Firestore first
    const docRef = db.collection('leads').doc(id);
    const doc = await docRef.get();
    if (!doc.exists) {
      throw new Error('Not found in Firestore');
    }
    await docRef.update({ status });
    const lead = { ...doc.data(), status };
    console.log(`[Firestore] Updated lead status to ${status} for: ${id}`);
    return res.json({ lead });
  } catch (error) {
    console.log('[Storage] Firestore sync pending. Updating lead status via local storage engine.');
    
    // Fallback to local leads
    const leads = getLocalLeads();
    const index = leads.findIndex(l => l.id === id);
    if (index === -1) {
      return res.status(404).json({ error: 'Lead not found' });
    }
    leads[index].status = status;
    saveLocalLeads(leads);
    
    return res.json({ lead: leads[index] });
  }
});


// ZIP Download endpoint to package and download the latest project source code
app.get('/api/download-zip', (req, res) => {
  try {
    const zip = new AdmZip();
    
    // Add local root files
    const rootFiles = [
      'server.js',
      'package.json',
      'index.html',
      'favicon.svg',
      'site.webmanifest',
      'robots.txt',
      'sitemap.xml',
      '404.html',
      '.env.example',
      'config.php',
      'api.php',
      'leads.php',
      'download_zip.php',
      '.htaccess',
      'firebase-blueprint.json',
      'firestore.rules'
    ];

    for (const file of rootFiles) {
      if (fs.existsSync(path.join(__dirname, file))) {
        zip.addLocalFile(path.join(__dirname, file));
      }
    }

    // Add local directories
    const directories = ['assets', 'images', 'src'];
    for (const dir of directories) {
      if (fs.existsSync(path.join(__dirname, dir))) {
        zip.addLocalFolder(path.join(__dirname, dir), dir);
      }
    }

    const zipBuffer = zip.toBuffer();

    res.setHeader('Content-Type', 'application/zip');
    res.setHeader('Content-Disposition', 'attachment; filename=dz_web_team_production_source.zip');
    res.send(zipBuffer);
  } catch (error) {
    console.error('Error generating ZIP:', error);
    res.status(500).send('Error generating ZIP archive.');
  }
});


// ZIP Download endpoint specifically for InfinityFree / cPanel (HTDOCS-only static build with PHP APIs)
app.get('/api/download-static-zip', (req, res) => {
  try {
    const zip = new AdmZip();
    
    // Add only production-ready files needed for Apache/PHP hosting
    const staticFiles = [
      'index.html',
      'favicon.svg',
      'site.webmanifest',
      'robots.txt',
      'sitemap.xml',
      '404.html',
      'config.php',
      'api.php',
      'leads.php',
      'download_zip.php',
      '.htaccess'
    ];

    for (const file of staticFiles) {
      if (fs.existsSync(path.join(__dirname, file))) {
        zip.addLocalFile(path.join(__dirname, file));
      }
    }

    // Add production directories (assets and images)
    const staticDirs = ['assets', 'images'];
    for (const dir of staticDirs) {
      if (fs.existsSync(path.join(__dirname, dir))) {
        zip.addLocalFolder(path.join(__dirname, dir), dir);
      }
    }

    const zipBuffer = zip.toBuffer();

    res.setHeader('Content-Type', 'application/zip');
    res.setHeader('Content-Disposition', 'attachment; filename=dz_web_team_static_build.zip');
    res.send(zipBuffer);
  } catch (error) {
    console.error('Error generating static ZIP:', error);
    res.status(500).send('Error generating static ZIP archive.');
  }
});


// Serve frontend assets securely
app.use('/assets', express.static(path.join(__dirname, 'assets')));

app.get('/favicon.svg', (req, res) => res.sendFile(path.join(__dirname, 'favicon.svg')));
app.get('/site.webmanifest', (req, res) => res.sendFile(path.join(__dirname, 'site.webmanifest')));
app.get('/robots.txt', (req, res) => res.sendFile(path.join(__dirname, 'robots.txt')));
app.get('/sitemap.xml', (req, res) => res.sendFile(path.join(__dirname, 'sitemap.xml')));
app.get('/404.html', (req, res) => res.sendFile(path.join(__dirname, '404.html')));

// Catch-all route to serve the Single Page Application's index.html
app.get('*', (req, res) => {
  res.sendFile(path.join(__dirname, 'index.html'));
});

app.listen(PORT, '0.0.0.0', () => {
  console.log(`[AI Studio] Server running on http://0.0.0.0:${PORT}`);
});
