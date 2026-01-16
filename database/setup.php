<?php
/**
 * Database Setup Script
 * 
 * This script creates the database schema and optionally loads sample data
 * Usage: php database/setup.php [--with-sample-data]
 */

// Load database configuration
$config = require __DIR__ . '/../config/database.php';

// Parse command line arguments
$loadSampleData = in_array('--with-sample-data', $argv);

try {
    // Connect to MySQL server (without selecting database)
    $dsn = sprintf(
        'mysql:host=%s;port=%s;charset=%s',
        $config['host'],
        $config['port'],
        $config['charset']
    );
    
    $pdo = new PDO($dsn, $config['username'], $config['password'], $config['options']);
    
    echo "Connected to MySQL server successfully.\n";
    
    // Read and execute schema SQL
    $schemaSQL = file_get_contents(__DIR__ . '/schema.sql');
    
    // Remove comments and split by semicolons
    $lines = explode("\n", $schemaSQL);
    $cleanSQL = '';
    foreach ($lines as $line) {
        $line = trim($line);
        // Skip empty lines and comment lines
        if (empty($line) || strpos($line, '--') === 0) {
            continue;
        }
        $cleanSQL .= $line . "\n";
    }
    
    // Split by semicolons and execute each statement
    $statements = array_filter(
        array_map('trim', explode(';', $cleanSQL)),
        function($stmt) {
            return !empty($stmt);
        }
    );
    
    echo "Executing schema creation...\n";
    foreach ($statements as $statement) {
        if (!empty($statement)) {
            try {
                $pdo->exec($statement);
            } catch (PDOException $e) {
                // Continue on errors like "database already exists"
                if (strpos($e->getMessage(), 'database exists') === false) {
                    throw $e;
                }
            }
        }
    }
    
    echo "Database schema created successfully.\n";
    
    // Load sample data if requested
    if ($loadSampleData) {
        echo "Loading sample data...\n";
        $sampleDataSQL = file_get_contents(__DIR__ . '/sample_data.sql');
        
        // Remove comments and split by semicolons
        $lines = explode("\n", $sampleDataSQL);
        $cleanSQL = '';
        foreach ($lines as $line) {
            $line = trim($line);
            // Skip empty lines and comment lines
            if (empty($line) || strpos($line, '--') === 0) {
                continue;
            }
            $cleanSQL .= $line . "\n";
        }
        
        $statements = array_filter(
            array_map('trim', explode(';', $cleanSQL)),
            function($stmt) {
                return !empty($stmt);
            }
        );
        
        foreach ($statements as $statement) {
            if (!empty($statement)) {
                $pdo->exec($statement);
            }
        }
        
        echo "Sample data loaded successfully.\n";
    }
    
    echo "\nDatabase setup completed successfully!\n";
    echo "Database: {$config['database']}\n";
    echo "Host: {$config['host']}:{$config['port']}\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
