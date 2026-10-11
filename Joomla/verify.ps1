param([string]$PhpPath = 'php', [switch]$SkipBuild)
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$repo = Split-Path $root -Parent
$errors = [System.Collections.Generic.List[string]]::new()
$warnings = [System.Collections.Generic.List[string]]::new()
function Require-Path([string]$Path) { if (-not (Test-Path -LiteralPath $Path)) { $errors.Add("Missing required path: $Path") } }

$required = @(
    'src\pkg_kaarbooking.xml','src\component\kaarbooking.xml','src\component\administrator\sql\install.mysql.utf8.sql',
    'src\component\script.php','src\component\administrator\sql\updates\mysql\0.2.0.sql','src\component\administrator\sql\updates\mysql\0.3.0.sql','src\component\administrator\sql\updates\mysql\0.5.0.sql','src\component\administrator\sql\updates\mysql\0.6.0.sql','src\component\administrator\sql\updates\mysql\0.7.0.sql','src\component\administrator\sql\updates\mysql\0.8.0.sql','src\language\en-GB\en-GB.pkg_kaarbooking.sys.ini',
    'src\modules\mod_kaarbooking_booking_form\mod_kaarbooking_booking_form.xml',
    'src\modules\mod_kaarbooking_package_grid\mod_kaarbooking_package_grid.xml',
    'src\plugins\api-authentication\kaarbooking\kaarbooking.xml','src\plugins\webservices\kaarbooking\kaarbooking.xml',
    'src\plugins\task\kaarbooking\kaarbooking.xml','API_SECURITY.md','PRODUCT_PLAN.md'
)
foreach ($item in $required) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\src\View\Livetrips\HtmlView.php','src\component\administrator\src\View\Inspections\HtmlView.php','src\component\administrator\src\Controller\DriversController.php','src\component\administrator\src\Controller\PackagesController.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\src\View\Customers\HtmlView.php','src\component\administrator\src\Controller\CustomersController.php','src\component\administrator\tmpl\customers\default.php','src\component\api\src\Controller\CustomerController.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\src\Domain\Payment\RazorpaySignature.php','src\component\administrator\src\Infrastructure\Payment\RazorpayGateway.php','src\component\api\src\Controller\PaymentsController.php','tests\Unit\RazorpaySignatureTest.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\site\src\Controller\CartController.php','src\component\site\src\Controller\CheckoutController.php','src\component\site\src\View\Cart\HtmlView.php','src\component\site\src\View\Checkout\HtmlView.php','src\component\site\tmpl\cart\default.php','src\component\site\tmpl\cart\default.xml','src\component\site\tmpl\checkout\default.php','src\component\site\tmpl\checkout\default.xml','src\component\administrator\sql\updates\mysql\0.7.0.sql')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\site\src\View\Paymentresult\HtmlView.php','src\component\site\tmpl\paymentresult\default.php','src\component\site\tmpl\paymentresult\default.xml','src\component\administrator\sql\updates\mysql\0.8.0.sql')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\modules\mod_kaarbooking_booking_form\language\en-GB\mod_kaarbooking_booking_form.sys.ini','src\modules\mod_kaarbooking_package_grid\language\en-GB\mod_kaarbooking_package_grid.sys.ini','src\plugins\api-authentication\kaarbooking\language\en-GB\plg_api-authentication_kaarbooking.sys.ini','src\plugins\task\kaarbooking\language\en-GB\plg_task_kaarbooking.sys.ini','src\plugins\webservices\kaarbooking\language\en-GB\plg_webservices_kaarbooking.sys.ini')) { Require-Path (Join-Path $root $item) }

$xmlFiles = Get-ChildItem -LiteralPath (Join-Path $root 'src') -Recurse -File -Filter *.xml
foreach ($file in $xmlFiles) { try { [xml](Get-Content -LiteralPath $file.FullName -Raw) | Out-Null } catch { $errors.Add("Invalid XML $($file.FullName): $($_.Exception.Message)") } }

$sql = Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\sql\install.mysql.utf8.sql') -Raw
foreach ($table in @('vehicle_types','companies','vehicles','drivers','customers','otp_challenges','api_sessions','document_types','documents','vehicle_inspections','media','packages','package_items','departures','quotes','bookings','booking_resources','booking_history','booking_passengers','payments','webhook_events','refunds','invoices','rides','driver_locations','notifications','app_layouts','audit_log')) {
    if ($sql -notmatch [regex]::Escape("#__kaar_$table")) { $errors.Add("Schema is missing #__kaar_$table") }
}
foreach ($column in @('access_hash','refresh_hash','otp_hash')) { if ($sql -notmatch [regex]::Escape($column)) { $errors.Add("Schema is missing hashed secret column $column") } }
foreach ($column in @('licence_number_hash','licence_number_masked','driver_id','date_of_birth','approval_status','country_code','state_region')) { if ($sql -notmatch [regex]::Escape($column)) { $errors.Add("Schema is missing required compliance/customer column $column") } }
if ($sql -match '(?i)`(access_token|refresh_token|otp)`') { $errors.Add('Schema appears to persist a plaintext OTP or token column.') }

$routeFile = Get-Content -LiteralPath (Join-Path $root 'src\plugins\webservices\kaarbooking\src\Extension\KaarBooking.php') -Raw
foreach ($route in @('auth/challenge','auth/verify','auth/refresh','auth/logout','vehicle-types','packages','bookings','rides','customer/profile','payments/razorpay/order','payments/razorpay/verify','payments/razorpay/webhook')) { if ($routeFile -notmatch [regex]::Escape($route)) { $errors.Add("API route missing: $route") } }
if ($routeFile -match '(?i)kyc[^\r\n]*(download|export)') { $errors.Add('A customer KYC download/export API route is forbidden.') }
$authController=Get-Content -LiteralPath (Join-Path $root 'src\component\api\src\Controller\AuthController.php') -Raw
$driverController=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Controller\DriversController.php') -Raw
if($authController -notmatch "-18 years" -or $authController -notmatch 'age_restricted'){$errors.Add('Passenger registration is missing server-side age enforcement.')}
if($driverController -notmatch "-18 years" -or $driverController -notmatch 'date_of_birth'){$errors.Add('Driver onboarding is missing server-side age enforcement.')}
$installer=Get-Content -LiteralPath (Join-Path $root 'src\component\script.php') -Raw
if($installer -notmatch 'MOD_KAARBOOKING_PACKAGE_GRID' -or $installer -notmatch "#__modules"){$errors.Add('Installer is missing the legacy raw module-title repair.')}
$configFile=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\config.xml') -Raw
foreach($field in @('api_enabled','api_otp_login_enabled','api_booking_enabled','api_realtime_enabled','api_kyc_enabled','driver_location_interval_seconds','google_maps_browser_key')){if($configFile -notmatch ('name="'+[regex]::Escape($field)+'"')){$errors.Add("Component option missing: $field")}}
foreach($field in @('payment_provider','razorpay_key_id','manual_payment_enabled','manual_payment_qr_url')){if($configFile -notmatch ('name="'+[regex]::Escape($field)+'"')){$errors.Add("Payment option missing: $field")}}
$paymentController=Get-Content -LiteralPath (Join-Path $root 'src\component\api\src\Controller\PaymentsController.php') -Raw
if($paymentController -notmatch 'paid_pending_confirmation' -or $paymentController -notmatch "status.*captured"){$errors.Add('Razorpay flow does not enforce captured payment and manual administrator confirmation.')}
foreach($marker in @("status='processing'","status='failed'",'payload_hash','getAffectedRows','processCapturedWebhook')){if($paymentController -notmatch [regex]::Escape($marker)){$errors.Add("Razorpay webhook retry/idempotency hardening is missing: $marker")}}
if($configFile -match 'razorpay_(key_secret|webhook_secret)'){$errors.Add('Razorpay secrets must not be stored in Joomla component parameters.')}
$kycApiController=Get-Content -LiteralPath (Join-Path $root 'src\component\api\src\Controller\KycController.php') -Raw
foreach($marker in @('#__kaar_document_types','kyc.original_deleted','.deleting-','#__kaar_audit_log')){if($kycApiController -notmatch [regex]::Escape($marker)){$errors.Add("Customer KYC lifecycle hardening is missing: $marker")}}
$bookingTemplate=Get-Content -LiteralPath (Join-Path $root 'src\component\site\tmpl\booking\default.php') -Raw
if($bookingTemplate -match '<script' -or $bookingTemplate -match 'new Razorpay'){$errors.Add('Booking template must not embed executable Razorpay scripts.')}
Require-Path (Join-Path $root 'src\component\media\js\razorpay-checkout.js')
$checkoutController=Get-Content -LiteralPath (Join-Path $root 'src\component\site\src\Controller\CheckoutController.php') -Raw
if($checkoutController -notmatch 'pricing_snapshot' -or $checkoutController -notmatch 'termsAcceptedAt' -or $checkoutController -notmatch "status'=>'pending_payment'"){$errors.Add('Checkout must freeze pricing, record terms acceptance, and remain pending payment.')}
foreach($marker in @('billing','passengers','#__kaar_booking_passengers')){if($checkoutController -notmatch [regex]::Escape($marker)){$errors.Add("Checkout is missing structured $marker data.")}}
$bookingSiteController=Get-Content -LiteralPath (Join-Path $root 'src\component\site\src\Controller\BookingController.php') -Raw
if($bookingSiteController -notmatch 'verifyRazorpay' -or $bookingSiteController -notmatch "status.*captured" -or $bookingSiteController -notmatch 'paid_pending_confirmation'){$errors.Add('Website Razorpay checkout verification is incomplete.')}

$phpFiles = @(Get-ChildItem -LiteralPath (Join-Path $root 'src') -Recurse -File -Filter *.php) + @(Get-ChildItem -LiteralPath (Join-Path $repo 'WordPress') -Recurse -File -Filter *.php)
$phpCommand = Get-Command $PhpPath -ErrorAction SilentlyContinue
if ($phpCommand) {
    foreach ($file in $phpFiles) { $output = & $phpCommand.Source -l $file.FullName 2>&1; if ($LASTEXITCODE -ne 0) { $errors.Add("PHP lint failed for $($file.FullName): $output") } }
} else { $warnings.Add("PHP executable '$PhpPath' was not found; PHP lint and PHPUnit were not run. Pass -PhpPath with its full path.") }

if (-not $SkipBuild -and $errors.Count -eq 0) { & (Join-Path $root 'build.ps1') | Out-Null }
$package = Join-Path $root 'build\pkg_kaarbooking_0.8.1.zip'
if (-not $SkipBuild) {
    Require-Path $package
    if (Test-Path -LiteralPath $package) {
        Add-Type -AssemblyName System.IO.Compression.FileSystem
        $archive = [IO.Compression.ZipFile]::OpenRead($package)
        try {
            $names = @($archive.Entries | ForEach-Object FullName)
            foreach ($entry in @('pkg_kaarbooking.xml','com_kaarbooking.zip','mod_kaarbooking_booking_form.zip','mod_kaarbooking_package_grid.zip','plg_api-authentication_kaarbooking.zip','plg_webservices_kaarbooking.zip','plg_task_kaarbooking.zip')) { if ($entry -notin $names) { $errors.Add("Package archive missing $entry") } }
            if ($names | Where-Object { $_ -match '\\' }) { $errors.Add('Package contains Windows-style ZIP paths; Joomla archives must use portable forward slashes.') }
            $manifestEntry=$archive.GetEntry('pkg_kaarbooking.xml')
            if($manifestEntry){$reader=[IO.StreamReader]::new($manifestEntry.Open());try{$packageXml=[xml]$reader.ReadToEnd();if($packageXml.extension.type -ne 'package'){$errors.Add('Root manifest type must be package.')}if($packageXml.extension.packagename -ne 'kaarbooking'){$errors.Add('Root manifest packagename must be kaarbooking.')}if($packageXml.extension.version -ne '0.8.1'){$errors.Add('Root manifest version does not match the release.')}if([string]::IsNullOrWhiteSpace($packageXml.extension.description.InnerText)){$errors.Add('Root manifest description is empty.')}}finally{$reader.Dispose()}}
            $nested=@{
                'com_kaarbooking.zip'=@('kaarbooking.xml','component','0.8.1');
                'mod_kaarbooking_booking_form.zip'=@('mod_kaarbooking_booking_form.xml','module','0.8.1');
                'mod_kaarbooking_package_grid.zip'=@('mod_kaarbooking_package_grid.xml','module','0.8.1');
                'plg_api-authentication_kaarbooking.zip'=@('kaarbooking.xml','plugin','0.8.1');
                'plg_webservices_kaarbooking.zip'=@('kaarbooking.xml','plugin','0.8.1');
                'plg_task_kaarbooking.zip'=@('kaarbooking.xml','plugin','0.8.1')
            }
            foreach($archiveName in $nested.Keys){$outerEntry=$archive.GetEntry($archiveName);if(!$outerEntry){continue};$memory=[IO.MemoryStream]::new();$source=$outerEntry.Open();try{$source.CopyTo($memory)}finally{$source.Dispose()};$memory.Position=0;$inner=[IO.Compression.ZipArchive]::new($memory,[IO.Compression.ZipArchiveMode]::Read,$false);try{$innerNames=@($inner.Entries|ForEach-Object FullName);if($innerNames|Where-Object{$_ -match '\\'}){$errors.Add("$archiveName contains Windows-style ZIP paths.")};$expected=$nested[$archiveName];$innerManifest=$inner.GetEntry($expected[0]);if(!$innerManifest){$errors.Add("$archiveName is missing manifest $($expected[0]).");continue};$innerReader=[IO.StreamReader]::new($innerManifest.Open());try{$innerXml=[xml]$innerReader.ReadToEnd();if($innerXml.extension.type -ne $expected[1]){$errors.Add("$archiveName manifest has incorrect extension type.")};if($innerXml.extension.version -ne $expected[2]){$errors.Add("$archiveName manifest version does not match the package.")};if([string]::IsNullOrWhiteSpace([string]$innerXml.extension.name)){$errors.Add("$archiveName manifest has no name.")};if([string]::IsNullOrWhiteSpace([string]$innerXml.extension.description)){$errors.Add("$archiveName manifest has no description.")}}finally{$innerReader.Dispose()}}catch{$errors.Add("$archiveName manifest is invalid: $($_.Exception.Message)")}finally{$inner.Dispose();$memory.Dispose()}}
        } finally { $archive.Dispose() }
    }
}

$vendorPhpunit = Join-Path $root 'vendor\bin\phpunit.bat'
if ($phpCommand -and (Test-Path -LiteralPath $vendorPhpunit)) { & $vendorPhpunit --configuration (Join-Path $root 'phpunit.xml.dist'); if ($LASTEXITCODE -ne 0) { $errors.Add('PHPUnit failed.') } }
elseif ($phpCommand) { $warnings.Add('PHPUnit dependencies are not installed; run composer install in Joomla/.') }

foreach ($warning in $warnings) { Write-Warning $warning }
if ($errors.Count -gt 0) { $errors | ForEach-Object { Write-Error $_ }; exit 1 }
Write-Host "Verification passed: $($xmlFiles.Count) XML files, $($phpFiles.Count) PHP files, schema/routes/privacy/package checks."
