<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Audit Appendix - Raw Data</title>
    <style>
        body { font-family: monospace; margin: 20px; background: #f5f5f5; }
        h1 { color: #333; }
        h2 { color: #666; margin-top: 40px; border-bottom: 2px solid #ccc; padding-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; background: white; }
        th { background: #333; color: white; padding: 10px; text-align: left; }
        td { padding: 8px; border-bottom: 1px solid #ddd; }
        tr:hover { background: #f9f9f9; }
        pre { background: white; padding: 15px; border: 1px solid #ddd; overflow-x: auto; }
    </style>
</head>
<body>
    <h1>Audit Evidence Appendix</h1>
    <p><a href="report.html">← Back to Main Report</a></p>
    
    <h2>Complete Database Tables</h2>
    <table>
        <tr><th>Table</th><th>Size (MB)</th><th>Rows</th><th>Engine</th></tr>
        <?php foreach ($results['database']['tables'] ?? [] as $table): ?>
        <tr>
            <td><?php echo esc_html($table['name']); ?></td>
            <td><?php echo number_format($table['size_mb'], 2); ?></td>
            <td><?php echo number_format($table['rows']); ?></td>
            <td><?php echo esc_html($table['engine'] ?? 'InnoDB'); ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    
    <h2>Raw JSON Data</h2>
    <pre><?php echo json_encode($results, JSON_PRETTY_PRINT); ?></pre>
</body>
</html>
