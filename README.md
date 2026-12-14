# ♻️ Notun Alo (নতুন আলো) — Bangladesh's Community Recycling Platform

**Notun Alo** ("New Light") is a full-stack community recycling platform connecting households in Bangladesh with collection agencies. It features an AI-powered bilingual chatbot (Bengali/English/Banglish), RAG knowledge base, reward points economy, environmental impact tracking, ML-based churn prediction, and smart agency assignment.

## 🚀 Features

- **🤖 AI Chatbot** — English/Bangla assistant that understands Banglish, answers general and platform questions through Gemini's free API tier, and schedules pickups through a validated confirmation flow
- **📚 RAG Knowledge Base** — 27 documents indexed in ChromaDB, multilingual embeddings, Gemini AI integration
- **💰 Reward Points** — Earn points per kg for paper and metal; plastic bottle pickups use agent-confirmed photo counts (transparent 5 pts, colored 3 pts per bottle)
- **🌍 Environmental Impact** — Track CO₂ saved, water saved, energy saved with gamification (10 ranks)
- **📊 ML Predictions** — Churn risk scoring, impact forecasting, smart agency assignment
- **🏪 Upcycle Shop** — Redeem points for eco-friendly products
- **👥 Agency Portal** — Task management, collection tracking, performance scoring
- **🧴 Plastic bottle photo review** — YOLO proposes bottle boxes/counts on plastic pickups; agents review/correct the counts before points are awarded
- **📱 Responsive Design** — Mobile-first, dark mode, bilingual toggle

## 🛠️ Tech Stack

| Layer | Technology |
|-------|------------|
| Backend | PHP 8.2, Apache, MySQL 8.0 |
| AI / ML | Python 3.11, Flask, ChromaDB, sentence-transformers |
| LLM | Google Gemini API (optional free tier), local rule-based fallback |
| Frontend | HTML5, CSS3, JavaScript, Tabler Icons |
| ML Models | scikit-learn (churn prediction, impact forecasting) |
| Deployment | Docker, Render, Aiven MySQL, Google Cloud Run |

## 📋 Prerequisites

- PHP 8.2+ (extensions: gd, zip, pdo_mysql, curl)
- MySQL 8.0+
- Python 3.11+
- Apache with mod_rewrite (or nginx)
- Git

## 🔧 Quick Start

```bash
# 1. Clone the repository
git clone https://github.com/your-org/notun-alo.git
cd notun-alo

# 2. Import the database
mysql -u root -p notun_alo < database/notun_alo.sql

# 3. Configure environment
cp .env.example .env
# Edit .env with your database credentials
# Add a Gemini API key to enable generated answers in the assistant

# 4. Start Apache and MySQL (e.g., via XAMPP)

# 5. Run database setup/migrations once after importing (visit in browser)
# Open http://localhost/notun_alo/init_db.php

# 6. (Optional) Start the RAG service
pip install -r requirements.txt
python ingest.py
python app.py

# 7. Visit the platform
# http://localhost/notun_alo/
```

Pickup requests require an estimated weight of at least **6 kg** through both the request form and chatbot. Exactly 6 kg is accepted.

## 🤖 AI assistant and pickup scheduling

The **General Assistant** and new conversations send general questions directly to Gemini with their own conversation history, bypassing cached canned replies and the document-only RAG shortcut. Platform account lookups and confirmed booking actions remain deterministic. Responses identify real model generation separately from local fallback; when a local fallback is shown, the chat displays an availability notice.

The assistant answers general environmental questions in Bangla or English, understands Banglish, and uses Notun Alo's configured rules for points and platform features. Account balance, impact, and pickup-history lookups are read from the logged-in user's records. It calculates point estimates deterministically (Paper: 15/kg; Metal: 30/kg; transparent bottles: 5 each; colored bottles: 3 each) and explains that final awards depend on actual collection weight or agent photo review. Any signed-in user can book through the chat state machine: it gathers category, weight (minimum 6 kg; chatbot maximum 100 kg), and a future date, shows a summary, and saves a pending pickup only after the user confirms. The app then attempts normal agency assignment; if none is available, the saved request stays pending.

To enable generative answers, create a Gemini API key in [Google AI Studio](https://aistudio.google.com/app/apikey) and put it in the private `.env` file as `GEMINI_API_KEY=...`. The default model is `gemini-3.8-flash`; Google's Gemini API currently lists this model's free tier, subject to project-specific rate limits and availability. Do not commit the real key or put it in browser code. When configured, chat messages are sent to Google's Gemini API for responses; users should not enter passwords, one-time codes, NID numbers, or payment details. Without a key, deterministic lookups, booking, and matched answers from the prepared FAQ still work.

The assistant retrieves relevant Q&A at request time from `docs/chatbot-platform-faq.txt` and `Phase 1 (RAG)/faq_recycling.txt`. The platform guide has priority and is checked against current application behavior. This is retrieval-augmented answering, not model fine-tuning: add a verified `Q:` / `Answer:` entry to either file and the matching answer is supplied to Gemini (or returned locally for supported FAQ questions when no key is configured). Google Search grounding and other hosted fallback providers are disabled in this free-tier integration. Answers use the prepared FAQ or retrieved documents. Keep the API project on Google's Free tier with billing disabled; application code cannot determine or enforce the Google project's billing tier. If the selected model times out or returns an unavailable/empty response, the assistant tries `gemini-3.5-flash-lite`, which has a free tier. If both model requests fail or their quotas are exhausted, it uses local FAQ/rule-based or document-snippet fallback answers. Invalid credentials stop hosted attempts. No Google Search tools or paid-provider upgrades are requested. Free-tier quotas are project-specific; see Google's [rate limits](https://ai.google.dev/gemini-api/docs/rate-limits) and [pricing](https://ai.google.dev/gemini-api/docs/pricing).

The optional document RAG service can provide answers grounded in the recycling knowledge base when `RAG_ENABLED=true` and its Flask service is running at `RAG_API_URL`. Gemini is then used as a fallback for questions that are not covered by retrieved documents.

## 🧴 Plastic bottle photo rewards

### Local Windows setup

Plastic pickups in the agency portal now use the trained YOLO detector. Agents can select up to 8 JPG/PNG/WEBP photos together (each up to 5 MB, total up to 30 MB). The server saves every original photo and its annotated preview, groups their detections into one pickup review, and shows the full gallery and aggregate counts to the agent. The flow is: upload photos → inspect all box overlays and proposed counts → correct the total counts if needed → confirm. A transparent bottle awards 5 points and a colored bottle awards 3 points. Confirming completes the pickup and credits the user's normal rewards balance once. “Retake photo” leaves the pickup assigned and awards nothing. The detector's predictions must be human-reviewed; the small training set is not reliable enough for automatic payment.

The detector uses the included checkpoint `ai-service/models/plastic_bottles/best.pt`. Create a dedicated Python environment from PowerShell at the repository root:

```powershell
py -3.14 -m venv .plastic-detector-venv
.\.plastic-detector-venv\Scripts\python.exe -m pip install --upgrade pip
.\.plastic-detector-venv\Scripts\python.exe -m pip install -r .\ai-service\plastic_detector_requirements.txt
```

Set `PLASTIC_DETECTOR_PYTHON` in the private `.env` file to the full path of `.plastic-detector-venv\Scripts\python.exe`. For example, use forward slashes in the value: `C:/Users/you/project/.plastic-detector-venv/Scripts/python.exe`. PHP calls this interpreter to run `ai-service/plastic_detector.py`; Apache/PHP must be allowed to run `exec()`. The PHP upload directory `uploads/plastic_reviews/` must be writable. In `php.ini`, set `upload_max_filesize=5M`, `post_max_size=32M`, and `max_file_uploads=8`, then restart Apache. Admins can open **Manage Pickups → View saved photos** to see each annotated image, each photo's detections, aggregate bottle counts, proposed or awarded points, and review history. Photo access is restricted to the assigned agency and admins.

Apply the database additions by opening `init_db.php` once while the local PHP/MySQL app is running. This creates the review table and its photo table. Users see the actual awarded points in **Recent Activity**. The model counts may need manual correction, especially for green or tinted bottles: its held-out test contained only a few distinct colored-bottle examples.

For deployment to another server, install the detector requirements and checkpoint there too, configure `PLASTIC_DETECTOR_PYTHON`, enable PHP `exec()`, and provide writable private photo storage. The local Windows path is not portable to a hosted deployment.

## 📚 Documentation

Full documentation is in the `docs/` directory:

| Document | Description |
|----------|-------------|
| Project Overview | System overview, features, innovations |
| System Architecture | Architecture diagrams, data flow |
| Tech Stack | Every technology explained |
| Database Schema | ER diagrams, tables, relationships |
| AI & RAG System | End-to-end pipeline documentation |
| Chatbot System | Circuit breaker, state machine, caching |
| API Reference | All endpoints with request / response |
| Deployment Guide | Docker, Render, Aiven, Cloud Run |
| Troubleshooting | Common issues and solutions |

## 🧪 Testing

```bash
# PHP lint
php -l *.php includes/*.php admin/*.php

# Python tests
pytest tests/
pytest ai-service/tests/
```

## 🌐 Deployment

### Render (Production)

```bash
# Push to GitHub — Render auto-deploys from main
git add .
git commit -m "Deploy latest changes"
git push origin main
```

### Docker

```bash
docker compose up -d
```

### RAG on Cloud Run

```powershell
.\deploy_to_cloudrun.ps1
```

## 👥 Team

Built by **GhostRiders** for the **ULAB** hackathon.

## 📄 License

This project was created for educational purposes as part of ULAB.
