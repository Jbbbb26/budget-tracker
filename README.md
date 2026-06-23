# BudgetWise — Student Budget Tracker

A web-based budget tracker for students with AI-powered recommendations.

## Requirements
- WAMP Server (Windows) running Apache + MySQL + PHP
- PHP 7.4+ with cURL enabled
- A web browser

## Setup Instructions

### 1. Place files in WAMP's www folder
Copy the entire `budget-tracker` folder to:
```
C:\wamp64\www\budget-tracker\
```

### 2. Set up the database
1. Start WAMP and open **phpMyAdmin** (http://localhost/phpmyadmin)
2. Click "New" to create a database, or just run the SQL file:
   - Click **Import** → Choose `database.sql` → Click **Go**
   - This creates the `student_budget` database with all tables and default categories

### 3. Configure the app
Open `config.php` and update these values if needed:
```php
define('DB_HOST', 'localhost');     // usually localhost
define('DB_USER', 'root');          // your MySQL username
define('DB_PASS', '');              // your MySQL password (empty by default in WAMP)
define('DB_NAME', 'student_budget');

// Get your API key from https://console.anthropic.com
define('ANTHROPIC_API_KEY', 'YOUR_ANTHROPIC_API_KEY_HERE');
```

### 4. Enable PHP cURL (for AI tips)
1. Open WAMP tray icon → PHP → PHP extensions → Check `php_curl`
2. Restart WAMP

### 5. Open the app
Visit: **http://localhost/budget-tracker/**

## Features
- Register/login with email and password
- Set your monthly budget
- Add and delete expenses with categories
- View spending breakdown by category with progress bars
- Budget ring showing % used
- Filter expenses by month and category
- AI recommendations based on your actual spending
- Fully responsive (mobile-friendly)

## AI Tips
The AI feature uses Claude (claude-sonnet-4-6) to analyze your spending and give personalized tips.
- Without an API key: fallback tips are shown based on basic spending rules
- With an API key: Claude generates personalized Filipino student-friendly advice

Get a free API key at https://console.anthropic.com

## File Structure
```
budget-tracker/
├── index.html          # Main frontend
├── style.css           # Styles
├── app.js              # Frontend JavaScript
├── config.php          # DB + API configuration
├── database.sql        # Database setup
└── api/
    ├── auth.php        # Login, register, logout
    ├── expenses.php    # Add, list, delete expenses
    ├── categories.php  # Get expense categories
    └── ai_tips.php     # AI-powered recommendations
```
