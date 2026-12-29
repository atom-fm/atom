param([int] $Port = 8155)

# Both catalogues share the templates, routes and isolated session fixtures.
& "$PSScriptRoot/../../yii2-catalogue/tests/pages.ps1" -Port $Port
