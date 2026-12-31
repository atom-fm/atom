# Start the Laravel example first. Each run uses a fresh session.
param([int] $Port = 8031)
$ErrorActionPreference = "Stop"
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession

function Test-CatalogueResponse($path, $code, $pattern, $body = $null) {
    $options = @{
        Uri = "http://127.0.0.1:$Port$path"
        WebSession = $session
        Headers = @{"X-Requested-With" = "Atom"}
        SkipHttpErrorCheck = $true
        TimeoutSec = 15
    }
    if ($null -ne $body) {
        $options.Method = "POST"
        $options.Body = $body
    }
    $response = Invoke-WebRequest @options
    if ($response.StatusCode -ne $code -or $response.Content -notmatch $pattern) {
        throw "Expected $code and '$pattern' at $path, received $($response.StatusCode)."
    }
    if ($response.Content -match 'name="_token" value="([^"]+)"') {
        $script:token = $Matches[1]
    }
    Write-Output "$code $path"
}

Test-CatalogueResponse "/" 200 "Product catalogue"
Test-CatalogueResponse "/products" 200 "Add product"
Test-CatalogueResponse "/archive" 404 "."
Test-CatalogueResponse "/products/new" 200 'name="_action" value="form\.submit\(true\)"'
Test-CatalogueResponse "/products/new" 419 "." @{_action="form.submit(true)"}
Test-CatalogueResponse "/products/new" 400 "" @{_token=$token; _action="form.submit(1)"}
$inputFields = @{_token=$token; _action="form.submit(false)"; name="Preview gauge"; description="Test item"; price="invalid"}
Test-CatalogueResponse "/products/new" 422 "Enter a price" $inputFields
$inputFields.price = "12.03"
Test-CatalogueResponse "/products/new" 200 "Preview gauge" $inputFields
foreach ($asset in "atom.js","morphdom.js","atom-morphdom.js","atom-dialog.css","tabler.min.css") {
    Test-CatalogueResponse "/assets/$asset" 200 "."
}
Test-CatalogueResponse "/assets/unknown.js" 404 "."
