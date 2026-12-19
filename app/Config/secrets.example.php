<?php
// app/Config/secrets.example.php
// Copy to secrets.php (or secrets.local.php for local dev) and fill in REAL credentials.
// NEVER commit secrets.php or include it in shareable backups/zips.
return [
    'db_host' => getenv('DB_HOST') ?: 'localhost',
    'db_name' => getenv('DB_NAME') ?: 'your_database_name',
    'db_user' => getenv('DB_USER') ?: 'your_database_user',
    'db_pass' => getenv('DB_PASS') ?: '',

    'groq_api_key' => getenv('GROQ_API_KEY') ?: '',
    'groq_model'   => getenv('GROQ_MODEL') ?: 'openai/gpt-oss-20b',
];
