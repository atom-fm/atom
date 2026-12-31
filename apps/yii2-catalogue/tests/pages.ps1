# Run against the local example with PowerShell 7. A new session isolates test data.
param([int] $Port = 8156)
$ErrorActionPreference = "Stop"
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession

function Test-CataloguePage($path, $status, $pattern, $form = $null) {
    $headers = @{"X-Requested-With" = "Atom"; "X-Atom-Intent" = "navigate"}
    $options = @{
        Uri = "http://127.0.0.1:$Port/products$path"
        WebSession = $session
        Headers = $headers
        SkipHttpErrorCheck = $true
        TimeoutSec = 10
    }
    if ($null -ne $form) {
        $headers["X-Atom-Intent"] = "action"
        $options.Method = "POST"
        $options.Body = $form
    }
    $response = Invoke-WebRequest @options
    if ($response.StatusCode -ne $status -or $response.Content -notmatch $pattern) {
        throw "Expected $status and '$pattern' at $path, got $($response.StatusCode)."
    }
    if ($response.Content -match 'name="_csrf" value="([^"]+)"') {
        $script:token = $Matches[1]
    }
    Write-Output "$status /products$path"
}

Test-CataloguePage "" 200 "Safety glasses"
Test-CataloguePage "?page=2" 200 "Steel ruler"
Test-CataloguePage "?page=invalid" 400 "."
Test-CataloguePage "?q=steel&sort=price" 200 "Steel ruler"
Test-CataloguePage "/new" 200 'name="_action" value="form\.submit\(true\)"'
Test-CataloguePage "/new" 400 "." @{_action="save"}
foreach ($action in "delete", "run", "save(1)", "form.submit(1)", "form.submit()", "input.save", "") {
    Test-CataloguePage "/new" 400 "." @{_csrf=$token; _action=$action}
}
$form = @{_csrf=$token; _action="form.submit(true)"; name="<Gauge>"; description="Test item"; price="bad"}
Test-CataloguePage "/new" 422 'role="alert"' $form
$form.price = "12.03"
$form._action = "form.submit(false)"
$form._csrf = $token
Test-CataloguePage "/new" 200 "Add product" $form
Test-CataloguePage "/10/edit" 404 "."
$form._action = "form.submit(true)"
$form._csrf = $token
Test-CataloguePage "/new" 200 "Product added" $form
Test-CataloguePage "" 200 "&lt;Gauge&gt;"
Test-CataloguePage "/10/edit" 200 "12.03"
$form.name = "Updated gauge"
$form._csrf = $token
Test-CataloguePage "/10/edit" 200 "Product changes saved" $form
Test-CataloguePage "/10/delete" 200 "Remove Updated gauge"
Test-CataloguePage "/10/delete" 400 "." @{_csrf=$token; _action="save"}
Test-CataloguePage "/10/delete" 200 "Product deleted" @{_csrf=$token; _action="delete"}
Test-CataloguePage "/10/edit" 404 "."
