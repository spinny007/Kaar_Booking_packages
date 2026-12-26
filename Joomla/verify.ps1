param([string]$PhpPath = 'php', [switch]$SkipBuild)
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$repo = Split-Path $root -Parent
$errors = [System.Collections.Generic.List[string]]::new()
$warnings = [System.Collections.Generic.List[string]]::new()
function Require-Path([string]$Path) { if (-not (Test-Path -LiteralPath $Path)) { $errors.Add("Missing required path: $Path") } }

$required = @(
    'src\pkg_kaarbooking.xml','src\package-script.php','src\component\kaarbooking.xml','src\component\administrator\sql\install.mysql.utf8.sql',
    'src\component\script.php','src\component\administrator\sql\updates\mysql\0.2.0.sql','src\component\administrator\sql\updates\mysql\0.3.0.sql','src\component\administrator\sql\updates\mysql\0.5.0.sql','src\component\administrator\sql\updates\mysql\0.6.0.sql','src\component\administrator\sql\updates\mysql\0.7.0.sql','src\component\administrator\sql\updates\mysql\0.8.0.sql','src\component\administrator\sql\updates\mysql\0.8.2.sql','src\component\administrator\sql\updates\mysql\0.8.3.sql','src\component\administrator\sql\updates\mysql\0.9.0.sql','src\component\administrator\sql\updates\mysql\0.9.1.sql','src\component\administrator\sql\updates\mysql\0.9.2.sql','src\component\administrator\sql\updates\mysql\0.10.0.sql','src\component\administrator\sql\updates\mysql\0.11.0.sql','src\component\administrator\sql\updates\mysql\0.12.0.sql','src\component\administrator\sql\updates\mysql\0.13.0.sql','src\language\en-GB\en-GB.pkg_kaarbooking.sys.ini',
    'src\modules\mod_kaarbooking_booking_form\mod_kaarbooking_booking_form.xml',
    'src\modules\mod_kaarbooking_package_grid\mod_kaarbooking_package_grid.xml',
    'src\plugins\api-authentication\kaarbooking\kaarbooking.xml','src\plugins\webservices\kaarbooking\kaarbooking.xml',
    'src\plugins\task\kaarbooking\kaarbooking.xml','API_SECURITY.md','API_CONTRACT.md','PRODUCT_PLAN.md','USER_GUIDE.md','RELEASE_0.9.1.md','RELEASE_0.9.2.md','RELEASE_0.10.0.md','RELEASE_0.11.0.md','RELEASE_0.12.0.md','RELEASE_0.13.0.md','RELEASE_1.0.0.md','openapi.yaml'
)
foreach ($item in $required) { Require-Path (Join-Path $root $item) }
$packageManifestSource=Get-Content -LiteralPath (Join-Path $root 'src\pkg_kaarbooking.xml') -Raw
if($packageManifestSource -notmatch '<scriptfile>script.php</scriptfile>'){$errors.Add('Package manifest must declare its lifecycle script.')}
$packageScript=Get-Content -LiteralPath (Join-Path $root 'src\package-script.php') -Raw
foreach($pluginGroup in @('webservices','task')){if($packageScript -notmatch [regex]::Escape("['$pluginGroup','kaarbooking']")){$errors.Add("Package lifecycle does not enable the $pluginGroup plugin.")}}
if($packageScript -match [regex]::Escape("['api-authentication','kaarbooking']") -or $packageScript -notmatch "' = 0'"){$errors.Add('Package lifecycle must keep the retired api-authentication plugin disabled.')}
foreach ($item in @('src\component\administrator\src\View\Livetrips\HtmlView.php','src\component\administrator\src\View\Inspections\HtmlView.php','src\component\administrator\src\Controller\DriversController.php','src\component\administrator\src\Controller\PackageController.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\src\View\Onboarding\HtmlView.php','src\component\administrator\src\Controller\OnboardingController.php','src\component\administrator\tmpl\onboarding\default.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\src\Controller\DemoController.php','USER_GUIDE_ARTICLE.html')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\layouts\workspace.php','src\component\media\css\administrator.css','src\component\api\src\Controller\SystemController.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\src\View\Customers\HtmlView.php','src\component\administrator\src\Controller\CustomersController.php','src\component\administrator\tmpl\customer\default.php','src\component\administrator\forms\filter_customers.xml','src\component\api\src\Controller\CustomerController.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\src\Domain\Payment\RazorpaySignature.php','src\component\administrator\src\Infrastructure\Payment\RazorpayGateway.php','src\component\api\src\Controller\PaymentsController.php','tests\Unit\RazorpaySignatureTest.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\src\Domain\Booking\AllocationPolicy.php','tests\Unit\AllocationPolicyTest.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\administrator\src\Domain\Compliance\ComplianceResult.php','src\component\administrator\src\Domain\Compliance\ComplianceEvaluator.php','src\component\administrator\src\Application\Compliance\ComplianceRecalculationService.php','src\component\administrator\src\Controller\ComplianceController.php','tests\Unit\ComplianceEvaluatorTest.php','tests\Unit\ComplianceMigrationTest.php')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\site\src\Controller\CartController.php','src\component\site\src\Controller\CheckoutController.php','src\component\site\src\View\Cart\HtmlView.php','src\component\site\src\View\Checkout\HtmlView.php','src\component\site\tmpl\cart\default.php','src\component\site\tmpl\cart\default.xml','src\component\site\tmpl\checkout\default.php','src\component\site\tmpl\checkout\default.xml','src\component\administrator\sql\updates\mysql\0.7.0.sql')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\component\site\src\View\Trip\HtmlView.php','src\component\site\tmpl\trip\default.php','src\component\site\src\Controller\TripController.php','src\component\administrator\sql\updates\mysql\0.8.0.sql')) { Require-Path (Join-Path $root $item) }
foreach ($item in @('src\modules\mod_kaarbooking_booking_form\language\en-GB\mod_kaarbooking_booking_form.sys.ini','src\modules\mod_kaarbooking_package_grid\language\en-GB\mod_kaarbooking_package_grid.sys.ini','src\plugins\api-authentication\kaarbooking\language\en-GB\plg_api-authentication_kaarbooking.sys.ini','src\plugins\task\kaarbooking\language\en-GB\plg_task_kaarbooking.sys.ini','src\plugins\webservices\kaarbooking\language\en-GB\plg_webservices_kaarbooking.sys.ini')) { Require-Path (Join-Path $root $item) }

$xmlFiles = Get-ChildItem -LiteralPath (Join-Path $root 'src') -Recurse -File -Filter *.xml
foreach ($file in $xmlFiles) { try { [xml](Get-Content -LiteralPath $file.FullName -Raw) | Out-Null } catch { $errors.Add("Invalid XML $($file.FullName): $($_.Exception.Message)") } }
$componentManifest=Get-Content -LiteralPath (Join-Path $root 'src\component\kaarbooking.xml') -Raw
if($componentManifest -notmatch '<folder>layouts</folder>'){$errors.Add('Component manifest must install the shared administrator layouts directory.')}

$sql = Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\sql\install.mysql.utf8.sql') -Raw
foreach ($table in @('vehicle_types','companies','vehicles','drivers','driver_vehicle_assignments','customers','otp_challenges','api_sessions','document_types','documents','compliance_events','vehicle_inspections','media','packages','package_items','departures','quotes','bookings','booking_resources','booking_history','booking_passengers','payments','webhook_events','refunds','invoices','rate_limits','rides','driver_locations','notifications','app_layouts','audit_log','price_plans')) {
    if ($sql -notmatch [regex]::Escape("#__kaar_$table")) { $errors.Add("Schema is missing #__kaar_$table") }
}
foreach ($column in @('access_hash','refresh_hash','otp_hash')) { if ($sql -notmatch [regex]::Escape($column)) { $errors.Add("Schema is missing hashed secret column $column") } }
foreach ($column in @('licence_number_hash','licence_number_masked','driver_id','date_of_birth','approval_status','country_code','state_region')) { if ($sql -notmatch [regex]::Escape($column)) { $errors.Add("Schema is missing required compliance/customer column $column") } }
foreach ($column in @('compliance_blocked','attention_code','attention_details','dedupe_key')) { if ($sql -notmatch [regex]::Escape($column)) { $errors.Add("Schema is missing compliance automation column $column") } }
if ($sql -match '(?i)`(access_token|refresh_token|otp)`') { $errors.Add('Schema appears to persist a plaintext OTP or token column.') }

$routeFile = Get-Content -LiteralPath (Join-Path $root 'src\plugins\webservices\kaarbooking\src\Extension\KaarBooking.php') -Raw
if($routeFile -notmatch 'BeforeApiRouteEvent' -or $routeFile -notmatch 'getRouter'){$errors.Add('Web-service plugin must use the Joomla 6 typed BeforeApiRouteEvent contract.')}
foreach ($route in @('system','auth/challenge','auth/verify','auth/refresh','auth/logout','vehicle-types','packages','bookings','bookings/:reference/quote','bookings/:reference/cancel','estimates','driver/trips','rides','customer/profile','payments/razorpay/order','payments/razorpay/verify','payments/razorpay/webhook')) { if ($routeFile -notmatch [regex]::Escape($route)) { $errors.Add("API route missing: $route") } }
if ($routeFile -match '(?i)kyc[^\r\n]*(download|export)') { $errors.Add('A customer KYC download/export API route is forbidden.') }
$apiBase=Get-Content -LiteralPath (Join-Path $root 'src\component\api\src\Controller\BaseJsonController.php') -Raw
foreach($marker in @('sendHeaders()','apiSessions()','application/problem+json','Retry-After','rateLimiter()','X-Kaar-API-Version','X-Request-ID','X-Content-Type-Options','pagination','requestId')){if($apiBase -notmatch [regex]::Escape($marker)){$errors.Add("API response contract is missing: $marker")}}
$adminAssets=Get-Content -LiteralPath (Join-Path $root 'src\component\media\joomla.asset.json') -Raw
if($adminAssets -notmatch 'com_kaarbooking.admin'){$errors.Add('Shared administrator workspace stylesheet is not registered.')}
$deskTemplate=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\tmpl\bookings\default_intro.php') -Raw
$listTemplate=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\tmpl\recordlist\default.php') -Raw
if($listTemplate -notmatch "LayoutHelper::render\('workspace'" -or $listTemplate -notmatch 'searchtools' -or $listTemplate -notmatch 'getListFooter'){$errors.Add('Lists must share the area tabs, search tools and pagination.')}
if($deskTemplate -notmatch 'demo.install' -or $deskTemplate -notmatch 'form.token'){$errors.Add('Bookings desk demo-data action is missing its protected form.')}
$demoController=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Controller\DemoController.php') -Raw
foreach($marker in @("authorise('core.admin'", "checkToken('post')", 'assertOperationalTablesAreEmpty', 'transactionStart', 'demo_data.installed')){if($demoController -notmatch [regex]::Escape($marker)){$errors.Add("Demo-data installer is missing safety control: $marker")}}
if($demoController -match "insertObject\([^\r\n]+\(object\)"){$errors.Add('Demo-data installer passes a temporary object to insertObject, which Joomla requires by reference.')}
$temporaryInsertPattern="insertObject\(\s*'[^']+'\s*,\s*\(object\)\s*\["
foreach($phpFile in Get-ChildItem -LiteralPath (Join-Path $root 'src') -Recurse -File -Filter *.php){$content=Get-Content -LiteralPath $phpFile.FullName -Raw;if($content -match $temporaryInsertPattern){$errors.Add("$($phpFile.FullName) passes a temporary object to insertObject; Joomla requires a named variable by reference.")}}
$authController=Get-Content -LiteralPath (Join-Path $root 'src\component\api\src\Controller\AuthController.php') -Raw
$driverModel=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Model\DriverModel.php') -Raw
if($authController -notmatch "-18 years" -or $authController -notmatch 'age_restricted'){$errors.Add('Passenger registration is missing server-side age enforcement.')}
if($driverModel -notmatch "-18 years" -or $driverModel -notmatch 'date_of_birth'){$errors.Add('Driver onboarding is missing server-side age enforcement.')}
$installer=Get-Content -LiteralPath (Join-Path $root 'src\component\script.php') -Raw
if($installer -notmatch 'MOD_KAARBOOKING_PACKAGE_GRID' -or $installer -notmatch "#__modules"){$errors.Add('Installer is missing the legacy raw module-title repair.')}
$onboardingController=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Controller\OnboardingController.php') -Raw
foreach($marker in @('#__kaar_driver_vehicle_assignments','inspection','#__kaar_audit_log','kaarbooking.assignment.manage')){if($onboardingController -notmatch [regex]::Escape($marker)){$errors.Add("Onboarding assignment workflow is missing: $marker")}}
if($deskTemplate -notmatch 'COM_KAARBOOKING_VERSION' -or $deskTemplate -notmatch 'version'){$errors.Add('Bookings desk does not render the installed component version.')}
$configFile=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\config.xml') -Raw
foreach($field in @('api_enabled','api_otp_login_enabled','api_booking_enabled','api_realtime_enabled','api_kyc_enabled','driver_location_interval_seconds','google_maps_browser_key')){if($configFile -notmatch ('name="'+[regex]::Escape($field)+'"')){$errors.Add("Component option missing: $field")}}
foreach($field in @('payment_provider','razorpay_key_id','manual_payment_enabled','manual_payment_qr_url')){if($configFile -notmatch ('name="'+[regex]::Escape($field)+'"')){$errors.Add("Payment option missing: $field")}}
$paymentController=Get-Content -LiteralPath (Join-Path $root 'src\component\api\src\Controller\PaymentsController.php') -Raw
$paymentService=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Application\Payment\PaymentService.php') -Raw
if($paymentService -notmatch 'BookingStatus::PaidPendingConfirmation' -or $paymentService -notmatch "status.*captured" -or $paymentService -match 'BookingStatus::Confirmed'){$errors.Add('Razorpay flow does not enforce captured payment and manual administrator confirmation.')}
foreach($marker in @('verifyCheckout','fetchPayment','payment_after_close','duplicate_payment','FOR UPDATE')){if($paymentService -notmatch [regex]::Escape($marker)){$errors.Add("Payment service is missing: $marker")}}
$webhookService=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Application\Payment\ReceiveWebhook.php') -Raw
foreach($marker in @("status = 'processing'","'failed'",'payload_hash','getAffectedRows','STALE_SECONDS','knowsOrder')){if($webhookService -notmatch [regex]::Escape($marker)){$errors.Add("Razorpay webhook retry/idempotency hardening is missing: $marker")}}
if($configFile -match 'razorpay_(key_secret|webhook_secret)'){$errors.Add('Razorpay secrets must not be stored in Joomla component parameters.')}
$kycApiController=Get-Content -LiteralPath (Join-Path $root 'src\component\api\src\Controller\KycController.php') -Raw
foreach($marker in @('#__kaar_document_types','kyc.original_deleted','.deleting-','#__kaar_audit_log')){if($kycApiController -notmatch [regex]::Escape($marker)){$errors.Add("Customer KYC lifecycle hardening is missing: $marker")}}
$bookingTemplate=Get-Content -LiteralPath (Join-Path $root 'src\component\site\tmpl\booking\default.php') -Raw
if($bookingTemplate -match '<script' -or $bookingTemplate -match 'new Razorpay'){$errors.Add('Booking template must not embed executable Razorpay scripts.')}
Require-Path (Join-Path $root 'src\component\media\js\razorpay-checkout.js')
$checkoutController=Get-Content -LiteralPath (Join-Path $root 'src\component\site\src\Controller\CheckoutController.php') -Raw
if($checkoutController -notmatch 'pricing_snapshot' -or $checkoutController -notmatch 'termsAcceptedAt' -or $checkoutController -notmatch "'status'\s*=>\s*'pending_payment'"){$errors.Add('Checkout must freeze pricing, record terms acceptance, and remain pending payment.')}
foreach($marker in @('billing','passengers','#__kaar_booking_passengers')){if($checkoutController -notmatch [regex]::Escape($marker)){$errors.Add("Checkout is missing structured $marker data.")}}
$tripController=Get-Content -LiteralPath (Join-Path $root 'src\component\site\src\Controller\TripController.php') -Raw
if($tripController -notmatch 'checkToken' -or $tripController -notmatch [regex]::Escape('links()->open') -or $tripController -notmatch 'completeCheckout'){$errors.Add('Website payment must require a form token, a valid signed link and server-side verification.')}
$oldMenu=$componentManifest -match 'view=dashboard'
if($oldMenu){$errors.Add('The administrator menu still opens the removed dashboard.')}
foreach($list in @('bookings','vehicles','drivers','companies','packages','vehicletypes','priceplans','inspections','kyc','customers')){Require-Path (Join-Path $root "src\component\administrator\forms\filter_$list.xml")}
$cancelService=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Application\Booking\CancelByCustomer.php') -Raw
if($tripController -notmatch [regex]::Escape('customerBookings()->find') -or $cancelService -notmatch 'cancel_requested'){$errors.Add('Customers may cancel only their own bookings, and paid ones only by request.')}
$adminBookingController=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Controller\BookingController.php') -Raw
$assignService=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Application\Booking\AssignBooking.php') -Raw
if($adminBookingController -notmatch [regex]::Escape('kaarbooking.booking.allocate') -or $adminBookingController -notmatch 'checkToken'){$errors.Add('Booking allocation is missing its permission or form token check.')}
foreach($marker in @('AllocationPolicy','hasConflict','FOR UPDATE','isCoveredThrough','booking.resources_allocated')){if($assignService -notmatch [regex]::Escape($marker)){$errors.Add("Booking allocation workflow is missing: $marker")}}
$complianceService=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Application\Compliance\ComplianceRecalculationService.php') -Raw
foreach($marker in @('ComplianceEvaluator','compliance_blocked','#__kaar_compliance_events','attention_code','dedupe_key','isCoveredThrough')){if($complianceService -notmatch [regex]::Escape($marker)){$errors.Add("Compliance automation service is missing: $marker")}}
$complianceController=Get-Content -LiteralPath (Join-Path $root 'src\component\administrator\src\Controller\ComplianceController.php') -Raw
foreach($marker in @("checkToken('post')",'kaarbooking.compliance.run','compliance.recalculated')){if($complianceController -notmatch [regex]::Escape($marker)){$errors.Add("Manual compliance action is missing safety control: $marker")}}

$phpFiles = @(Get-ChildItem -LiteralPath (Join-Path $root 'src') -Recurse -File -Filter *.php) + @(Get-ChildItem -LiteralPath (Join-Path $repo 'WordPress') -Recurse -File -Filter *.php)
$phpCommand = Get-Command $PhpPath -ErrorAction SilentlyContinue
if ($phpCommand) {
    foreach ($file in $phpFiles) { $output = & $phpCommand.Source -l $file.FullName 2>&1; if ($LASTEXITCODE -ne 0) { $errors.Add("PHP lint failed for $($file.FullName): $output") } }
} else { $warnings.Add("PHP executable '$PhpPath' was not found; PHP lint and PHPUnit were not run. Pass -PhpPath with its full path.") }

if (-not $SkipBuild -and $errors.Count -eq 0) { & (Join-Path $root 'build.ps1') | Out-Null }
$package = Join-Path $root 'build\pkg_kaarbooking_1.0.0.zip'
if (-not $SkipBuild) {
    Require-Path $package
    if (Test-Path -LiteralPath $package) {
        Add-Type -AssemblyName System.IO.Compression.FileSystem
        $archive = [IO.Compression.ZipFile]::OpenRead($package)
        try {
            $names = @($archive.Entries | ForEach-Object FullName)
            foreach ($entry in @('pkg_kaarbooking.xml','script.php','com_kaarbooking.zip','mod_kaarbooking_booking_form.zip','mod_kaarbooking_package_grid.zip','plg_api-authentication_kaarbooking.zip','plg_webservices_kaarbooking.zip','plg_task_kaarbooking.zip')) { if ($entry -notin $names) { $errors.Add("Package archive missing $entry") } }
            if ($names | Where-Object { $_ -match '\\' }) { $errors.Add('Package contains Windows-style ZIP paths; Joomla archives must use portable forward slashes.') }
            $manifestEntry=$archive.GetEntry('pkg_kaarbooking.xml')
            if($manifestEntry){$reader=[IO.StreamReader]::new($manifestEntry.Open());try{$packageXml=[xml]$reader.ReadToEnd();if($packageXml.extension.type -ne 'package'){$errors.Add('Root manifest type must be package.')}if($packageXml.extension.packagename -ne 'kaarbooking'){$errors.Add('Root manifest packagename must be kaarbooking.')}if($packageXml.extension.version -ne '1.0.0'){$errors.Add('Root manifest version does not match the release.')}if([string]::IsNullOrWhiteSpace($packageXml.extension.description.InnerText)){$errors.Add('Root manifest description is empty.')}}finally{$reader.Dispose()}}
            $nested=@{
                'com_kaarbooking.zip'=@('kaarbooking.xml','component','1.0.0');
                'mod_kaarbooking_booking_form.zip'=@('mod_kaarbooking_booking_form.xml','module','1.0.0');
                'mod_kaarbooking_package_grid.zip'=@('mod_kaarbooking_package_grid.xml','module','1.0.0');
                'plg_api-authentication_kaarbooking.zip'=@('kaarbooking.xml','plugin','1.0.0');
                'plg_webservices_kaarbooking.zip'=@('kaarbooking.xml','plugin','1.0.0');
                'plg_task_kaarbooking.zip'=@('kaarbooking.xml','plugin','1.0.0')
            }
            foreach($archiveName in $nested.Keys){$outerEntry=$archive.GetEntry($archiveName);if(!$outerEntry){continue};$memory=[IO.MemoryStream]::new();$source=$outerEntry.Open();try{$source.CopyTo($memory)}finally{$source.Dispose()};$memory.Position=0;$inner=[IO.Compression.ZipArchive]::new($memory,[IO.Compression.ZipArchiveMode]::Read,$false);try{$innerNames=@($inner.Entries|ForEach-Object FullName);if($innerNames|Where-Object{$_ -match '\\'}){$errors.Add("$archiveName contains Windows-style ZIP paths.")};$expected=$nested[$archiveName];$innerManifest=$inner.GetEntry($expected[0]);if(!$innerManifest){$errors.Add("$archiveName is missing manifest $($expected[0]).");continue};$innerReader=[IO.StreamReader]::new($innerManifest.Open());try{$innerXml=[xml]$innerReader.ReadToEnd();if($innerXml.extension.type -ne $expected[1]){$errors.Add("$archiveName manifest has incorrect extension type.")};if($innerXml.extension.version -ne $expected[2]){$errors.Add("$archiveName manifest version does not match the package.")};if([string]::IsNullOrWhiteSpace([string]$innerXml.extension.name)){$errors.Add("$archiveName manifest has no name.")};if([string]::IsNullOrWhiteSpace([string]$innerXml.extension.description)){$errors.Add("$archiveName manifest has no description.")}}finally{$innerReader.Dispose()}}catch{$errors.Add("$archiveName manifest is invalid: $($_.Exception.Message)")}finally{$inner.Dispose();$memory.Dispose()}}
        } finally { $archive.Dispose() }
    }
}

$wpPackage = Join-Path $root 'build\plg_wordpress_kaar_booking_1.0.0.zip'
if (-not $SkipBuild) {
    Require-Path $wpPackage
    if (Test-Path -LiteralPath $wpPackage) {
        Add-Type -AssemblyName System.IO.Compression.FileSystem
        $archive = [IO.Compression.ZipFile]::OpenRead($wpPackage)
        try {
            $names = @($archive.Entries | ForEach-Object FullName)
            if ('kaar-booking/kaar-booking.php' -notin $names) { $errors.Add('WordPress package must contain kaar-booking/kaar-booking.php.') }
            if ($names | Where-Object { $_ -notmatch '^kaar-booking/' }) { $errors.Add('Every file of the WordPress package must be in the folder kaar-booking, or an update installs a second plugin.') }
        } finally { $archive.Dispose() }
    }
}

$vendorPhpunit = Join-Path $root 'vendor\bin\phpunit.bat'
if ($phpCommand -and (Test-Path -LiteralPath $vendorPhpunit)) { & $vendorPhpunit --configuration (Join-Path $root 'phpunit.xml.dist'); if ($LASTEXITCODE -ne 0) { $errors.Add('PHPUnit failed.') } }
elseif ($phpCommand) { $warnings.Add('PHPUnit dependencies are not installed; run composer install in Joomla/.') }

foreach ($warning in $warnings) { Write-Warning $warning }
if ($errors.Count -gt 0) { $errors | ForEach-Object { Write-Error $_ }; exit 1 }
Write-Host "Verification passed: $($xmlFiles.Count) XML files, $($phpFiles.Count) PHP files, schema/routes/privacy/package checks."
