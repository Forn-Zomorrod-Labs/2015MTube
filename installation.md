# Installation

Follow these steps to get the project up and running:

1. **Install PHP**
   Make sure you have the latest version of PHP installed on your system.
- *Windows:* Download from the official PHP website.
- *Mac (Homebrew):* `brew install php`
- *Linux (Ubuntu/Debian):* `sudo apt install php`

2. Get YouTube Data API v3 Key

4. Download repository
   Download this repository:
   If you have Git:
   ```bash
   git clone https://github.com/Wert1209yt/2015MTube
   ```
   Or:
   Download zip on the code tab.
   
   And open downloaded folder/unarchived zip.

3. Save API key to config
  - Open .env.example and change the value API_KEY (after =) to your API key
  - If you want open on tablet change IS_TABLET to `true`
  - Rename `.env.example` to `.env`

4. **Run the Server**
   Start the local PHP development server by running the following command in your terminal:
   ```bash
   php -S localhost:8000 main.php
   ```
   Open `http://localhost:8000` in your browser.