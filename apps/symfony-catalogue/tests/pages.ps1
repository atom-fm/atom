# Run against an empty, disposable Symfony catalogue on port 8158 using PowerShell 7.
$ErrorActionPreference='Stop'
$session=New-Object Microsoft.PowerShell.Commands.WebRequestSession
function Test-CatalogueResponse($path,$status,$pattern,$form=$null) {
    $options=@{Uri="http://127.0.0.1:8158$path"; WebSession=$session; SkipHttpErrorCheck=$true; Headers=@{"X-Requested-With"="Atom"}}
    if ($null -ne $form){$options.Method="POST";$options.Body=$form}
    $r=Invoke-WebRequest @options
    "$path $($r.StatusCode)"
    if($r.StatusCode -ne $status -or $r.Content -notmatch $pattern){throw "Expected $pattern and $status"}
    if($r.Content -match 'name="_csrf" value="([^"]+)"'){$script:token=$Matches[1]}
    if ($form._action -eq 'form.submit(true)' -and $path -eq '/products/new' -and $status -eq 200) {
        if ($r.Content -notmatch 'href="/products/(\d+)/edit"[^>]*aria-label="Edit Test gauge"') { throw 'Cannot identify the created fixture.' }
        $script:productId=$Matches[1]
    }
}
Test-CatalogueResponse '/' 200 'No products yet'
Test-CatalogueResponse '/non-existent-page' 404 '.'
foreach($a in 'atom.js','morphdom.js','atom-morphdom.js','atom-dialog.css','tabler.min.css'){Test-CatalogueResponse "/assets/$a" 200 '.'}
Test-CatalogueResponse '/products/new' 200 'name="_action" value="form\.submit\(true\)"'
Test-CatalogueResponse '/products/new' 403 '.' @{_action='save'}
Test-CatalogueResponse '/products/new' 400 '' @{_action='delete';_csrf=$token}
Test-CatalogueResponse '/products/new' 400 '' @{_action='form.submit(1)';_csrf=$token}
$d=@{_action='form.submit(true)';_csrf=$token; name='Test gauge'; description='Test item';price='bad'}
Test-CatalogueResponse '/products/new' 422 'Enter a price' $d
$d.price='12.03';$d._csrf=$token
$d._action='form.submit(false)'
Test-CatalogueResponse '/products/new' 200 'Add product' $d
$newToken=$token
Test-CatalogueResponse '/products' 200 'No products yet'
Test-CatalogueResponse '/products/new' 403 "." @{_action='form.submit(true)';_csrf=$token}
$d._action='form.submit(true)';$d._csrf=$newToken
Test-CatalogueResponse '/products/new' 200 'Product added' $d
Test-CatalogueResponse "/products/$productId/edit" 200 '12.03'
Test-CatalogueResponse "/products/$productId/edit" 403 "." $d
$d.name='Edited gauge';$d._csrf=$token
Test-CatalogueResponse "/products/$productId/edit" 200 'Product changes saved' $d
Test-CatalogueResponse "/products/$productId/delete" 200 'Remove Edited gauge'
Test-CatalogueResponse "/products/$productId/delete" 200 'Product deleted' @{_csrf=$token;_action='delete'}
Test-CatalogueResponse '/products' 200 'No products yet'
