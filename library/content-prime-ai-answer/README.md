<p align="center">
  <a href="https://github.com/matyo91/prime-ai-answer">
    <img src="logo.png" width="auto" height="128px" alt="Prime AI Answer">
  </a>
</p>

**Prime AI Answer** is a fully **modular** and **AI-agnostic** automation system designed to **scrape social media posts** from various platforms and **generate intelligent responses**. The project supports **any AI model on the market** for natural language processing and uses **Uniflow** for workflow automation, making it highly flexible for different use cases.  

This system enables **automated engagement with social media posts**, applicable to **content automation, research, AI-driven interactions, and social media monitoring**.  

## **⚙️ Features**  
✔ **Multi-platform compatibility** – Works with LinkedIn, Twitter, Reddit, Facebook, and other networks  
✔ **AI-agnostic design** – Compatible with OpenAI, Claude, Gemini, LLaMA, Mistral, or any AI model  
✔ **Automation with Chromium** – Reads LinkedIn posts visible to the authenticated session
✔ **Workflow orchestration with [Uniflow](https://uniflow.io)** – Manages AI interactions, API requests, and logic execution  
✔ **Scalability** – Dockerized for easy deployment and scheduled execution  
✔ **Modular architecture** – Allows integration with external APIs or third-party services  

## **🛠️ Tech Stack**  
🔹 **PHP** – HTTP endpoint and command-line automation
🔹 **Chromium and ChromeDriver** – Browser navigation and post extraction
🔹 **[Uniflow](https://uniflow.io)** – Workflow automation and process management  
🔹 **Any AI Model** – Compatible with OpenAI GPT-4, Claude, Gemini, LLaMA, Mistral, Grok, or custom models  
🔹 **Docker & Docker Compose** – Containerized environment for easy deployment  

## **🚀 Installation & Setup**  
### **1️⃣ Clone the repository**  
```sh
git clone https://github.com/yourusername/prime-ai-answer.git
cd prime-ai-answer
```

### **2️⃣ Build and start the service**  
```sh
docker-compose build
docker-compose up -d
```

### HTTP endpoint

Send `POST /scrape_linkedin` with a JSON body containing `profile_url` (an HTTPS LinkedIn URL) and `session_cookie` (the `li_at` cookie of the authorized session). The response contains `success` and `posts`, or `success` and `error`. Keep the service on a trusted network because callers submit a session cookie.

### Run the login command manually

Configure `PROFILE_URL`, `LINKEDIN_EMAIL` and `LINKEDIN_PASSWORD` in the command environment. The command emits a JSON array, and stops if LinkedIn requires a browser interaction to authenticate.

```sh
docker compose run --rm --env PROFILE_URL --env LINKEDIN_EMAIL --env LINKEDIN_PASSWORD scraper php scraper-login.php
```

For a local run outside Docker, install dependencies with `composer install` and put a compatible `chromedriver` on `PATH`. Use `WEBDRIVER_CHROME_DRIVER` and `CHROMIUM_BINARY` when either executable is in a custom location.

## **📝 Usage**  
1️⃣ **Scraping social media posts**  
   - The system fetches posts from a specified user profile.  
   - Custom selectors can be adjusted for different platforms.  

2️⃣ **Generating AI-powered responses**  
   - Extracted content is sent to **any AI model** via Uniflow for contextual response generation.  

3️⃣ **Automating responses**  
   - The AI-generated replies can be posted back to the platform (if configured).  

4️⃣ **Scheduling execution**  
   - The `cronjob` file contains an example for environments that schedule the login command.

## **⚠️ Disclaimer**  
This project is intended for **educational and research purposes only**.  
Unauthorized scraping and automation of social media interactions may violate platform policies.  
**Use responsibly and ensure compliance with platform terms of service.**
