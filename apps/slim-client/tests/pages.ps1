# Start the Slim example first. Each run uses a fresh session.
param([int] $Port = 8030)
$ErrorActionPreference = "Stop"
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession

function Test-NotesResponse($path, $code, $pattern, $body = $null) {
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
    if ($response.Content -match 'name="_csrf" value="([^"]+)"') {
        $script:token = $Matches[1]
    }
    Write-Output "$code $path"
}

Test-NotesResponse "/archive" 200 "No saved notes yet"
Test-NotesResponse "/" 200 'name="_action" value="form\.submit\(true\)"'
Test-NotesResponse "/" 403 "Your session expired" @{_action="save"; note="Invalid token"}
Test-NotesResponse "/" 400 "^$" @{_csrf=$token; _action="viewData"; note="Invalid action"}
Test-NotesResponse "/" 400 "^$" @{_csrf=$token; note="Missing action"}
Test-NotesResponse "/" 400 "" @{_csrf=$token; _action="form.submit(1)"}
Test-NotesResponse "/" 200 "Preview only" @{_csrf=$token; _action="form.submit(false)"; note="Preview only"}
Test-NotesResponse "/" 422 "Enter at least 3 characters" @{_csrf=$token; _action="save"; note="Hi"}
Test-NotesResponse "/archive" 200 "No saved notes yet"
Test-NotesResponse "/" 200 "Note saved" @{_csrf=$token; _action="form.submit(true)"; note="Check <north>"}
Test-NotesResponse "/archive" 200 "Check &lt;north&gt;"
Test-NotesResponse "/archive" 405 "." @{_csrf=$token; _action="save"; note="Unexpected post"}
foreach ($asset in "atom.js", "morphdom.js", "atom-morphdom.js", "tabler.min.css", "atom-dialog.css") {
    Test-NotesResponse "/assets/$asset" 200 "."
}
Test-NotesResponse "/assets/unknown.js" 404 "."
