<?php
declare(strict_types=1);

// The PDF uses the same escaped customer-facing document as the browser preview.
function qd_pdf_filename(array $q): string {
    return sprintf('CGS-Q%05d-R%02d.pdf', (int)($q['quote_root_id']??$q['id']), (int)$q['revision']);
}
function qd_pdf_logo(): string {
    $path = dirname(__DIR__).'/assets/brand/cgs-black.png';
    $bytes = file_get_contents($path);
    if ($bytes === false || $bytes === '') throw new RuntimeException('Quotation logo unavailable.');
    return 'data:image/png;base64,'.base64_encode($bytes);
}
function qd_pdf_html(array $q, array $rows, array $s): string {
    ob_start();
    try {
        qd_render($q, $rows, $s, '', true);
        return (string)ob_get_contents();
    } finally { ob_end_clean(); }
}
function qd_pdf_bytes(array $q, array $rows, array $s): string {
    $autoload = dirname(__DIR__).'/vendor/autoload.php';
    if (is_file($autoload)) require_once $autoload;
    if (!class_exists(\Dompdf\Dompdf::class)) throw new RuntimeException('PDF library not installed.');
    $options = new \Dompdf\Options();
    $options->setIsRemoteEnabled(false);
    $options->setIsPhpEnabled(false);
    $options->setIsJavascriptEnabled(false);
    $options->setChroot(dirname(__DIR__).'/assets');
    $options->setDefaultFont('DejaVu Sans');
    $pdf = new \Dompdf\Dompdf($options);
    $pdf->loadHtml(qd_pdf_html($q,$rows,$s), 'UTF-8');
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();
    $bytes = $pdf->output();
    if (!is_string($bytes) || !str_starts_with($bytes,'%PDF-') || strlen($bytes)<1000) throw new RuntimeException('PDF generation failed.');
    return $bytes;
}
function qd_pdf_download(array $q,array $rows,array $s): never {
    try {
        $bytes = qd_pdf_bytes($q,$rows,$s);
        if (headers_sent()) throw new RuntimeException('Response already started.');
    } catch (Throwable $ex) {
        error_log('CGS quotation PDF: '.$ex->getMessage());
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Unable to generate quotation PDF. Please check the PDF dependency and PHP error log. The browser preview remains available.');
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="'.qd_pdf_filename($q).'"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $bytes;
    exit;
}
