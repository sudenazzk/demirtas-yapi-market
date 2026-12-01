<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$invoiceId=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if(!$invoiceId) exit('Geçersiz fatura.');

$invoice=$pdo->prepare("SELECT i.*,a.account_name,a.account_code,a.tax_number,a.tax_office,a.phone,a.email,a.province,a.district FROM sales_invoices i JOIN accounts a ON a.account_id=i.account_id WHERE i.invoice_id=?");
$invoice->execute([$invoiceId]);
$invoice=$invoice->fetch(PDO::FETCH_ASSOC);
if(!$invoice) exit('Fatura bulunamadı.');

$lines=$pdo->prepare("SELECT l.*,p.product_name,p.product_code,COALESCE(p.barcode,'') barcode FROM sales_invoice_lines l JOIN products p ON p.product_id=l.product_id WHERE l.invoice_id=?");
$lines->execute([$invoiceId]);
$lines=$lines->fetchAll(PDO::FETCH_ASSOC);

$x=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8');
$fmt=static fn(float $v):string=>number_format($v,2,'.','');

$xml='<?xml version="1.0" encoding="UTF-8"?>';
$xml.='<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">';
$xml.='<cbc:UBLVersionID>2.1</cbc:UBLVersionID>';
$xml.='<cbc:CustomizationID>TR1.2</cbc:CustomizationID>';
$xml.='<cbc:ProfileID>TEMELFATURA</cbc:ProfileID>';
$xml.='<cbc:ID>'.$x($invoice['invoice_no']).'</cbc:ID>';
$xml.='<cbc:CopyIndicator>false</cbc:CopyIndicator>';
$xml.='<cbc:IssueDate>'.$x($invoice['invoice_date']).'</cbc:IssueDate>';
$xml.='<cbc:InvoiceTypeCode>SATIS</cbc:InvoiceTypeCode>';
$xml.='<cbc:DocumentCurrencyCode>'.$x($invoice['currency_code']).'</cbc:DocumentCurrencyCode>';
$xml.='<cbc:LineCountNumeric>'.count($lines).'</cbc:LineCountNumeric>';

$xml.='<cac:AccountingSupplierParty><cac:Party><cac:PartyName><cbc:Name>Demirtaş Yapı Market</cbc:Name></cac:PartyName><cac:PartyIdentification><cbc:ID schemeID="TCKN">00000000000</cbc:ID></cac:PartyIdentification></cac:Party></cac:AccountingSupplierParty>';
$xml.='<cac:AccountingCustomerParty><cac:Party><cac:PartyName><cbc:Name>'.$x($invoice['account_name']).'</cbc:Name></cac:PartyName>';
if($invoice['tax_number']) $xml.='<cac:PartyIdentification><cbc:ID schemeID="'.(strlen((string)$invoice['tax_number'])===11?'TCKN':'VKN').'">'.$x($invoice['tax_number']).'</cbc:ID></cac:PartyIdentification>';
$xml.='</cac:Party></cac:AccountingCustomerParty>';

foreach($lines as$i=>$line){
 $lineId=$i+1;
 $xml.='<cac:InvoiceLine>';
 $xml.='<cbc:ID>'.$lineId.'</cbc:ID>';
 $xml.='<cbc:InvoicedQuantity unitCode="C62">'.$x($line['quantity']).'</cbc:InvoicedQuantity>';
 $xml.='<cbc:LineExtensionAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$line['line_subtotal']-(float)$line['line_discount']).'</cbc:LineExtensionAmount>';
 $xml.='<cac:Item><cbc:Name>'.$x($line['product_name']).'</cbc:Name><cac:SellersItemIdentification><cbc:ID>'.$x($line['product_code']).'</cbc:ID></cac:SellersItemIdentification></cac:Item>';
 $xml.='<cac:Price><cbc:PriceAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$line['unit_price']).'</cbc:PriceAmount></cac:Price>';
 $xml.='<cac:TaxTotal><cbc:TaxAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$line['line_vat']).'</cbc:TaxAmount><cac:TaxSubtotal><cbc:TaxableAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$line['line_subtotal']-(float)$line['line_discount']).'</cbc:TaxableAmount><cbc:TaxAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$line['line_vat']).'</cbc:TaxAmount><cac:TaxCategory><cbc:Percent>'.$fmt((float)$line['vat_rate']).'</cbc:Percent><cac:TaxScheme><cbc:Name>KDV</cbc:Name></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>';
 $xml.='</cac:InvoiceLine>';
}

$xml.='<cac:TaxTotal><cbc:TaxAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$invoice['vat_total']).'</cbc:TaxAmount></cac:TaxTotal>';
$xml.='<cac:LegalMonetaryTotal>';
$xml.='<cbc:LineExtensionAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$invoice['subtotal']).'</cbc:LineExtensionAmount>';
$xml.='<cbc:TaxExclusiveAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$invoice['subtotal']-(float)$invoice['discount_total']).'</cbc:TaxExclusiveAmount>';
$xml.='<cbc:TaxInclusiveAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$invoice['grand_total']).'</cbc:TaxInclusiveAmount>';
$xml.='<cbc:AllowanceTotalAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$invoice['discount_total']).'</cbc:AllowanceTotalAmount>';
$xml.='<cbc:PayableAmount currencyID="'.$x($invoice['currency_code']).'">'.$fmt((float)$invoice['grand_total']).'</cbc:PayableAmount>';
$xml.='</cac:LegalMonetaryTotal>';
$xml.='</Invoice>';

header('Content-Type: application/xml; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$invoice['invoice_no'].'.xml"');
echo $xml;
