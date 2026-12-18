<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="https://unpkg.com/@tabler/core@1.4.0/dist/css/tabler.min.css">
    <style>
        #note-actions:not([hidden]) {
            display: block;
        }
        @media (prefers-reduced-motion: no-preference) {
            .save-notice {
                transition: opacity 160ms ease;
            }
            .save-notice[data-atom-leaving] {
                opacity: 0;
            }
            #note-help {
                transition: opacity 160ms ease, display 160ms allow-discrete;
            }
            #note-help[hidden] {
                opacity: 0;
            }
            @starting-style {
                #note-help:not([hidden]) { opacity: 0; }
            }
        }
    </style>
    <script defer src="/assets/atom.js"></script>
</head>
<body>
    <div class="page" atom:update-root>
        <nav class="navbar navbar-light" aria-label="Pages">
            <div class="container-xl">
                <div class="nav nav-pills">
                    @foreach (["/" => "Field notes", "/archive" => "Archive"] as $href => $label)
                        <a class="nav-link{{ $title === $label ? " active" : "" }}"
                           href="{{ $href }}" atom:navigate @if ($title === $label) aria-current="page" @endif>
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
                <div class="dropdown">
                    <button type="button" class="btn dropdown-toggle" atom:toggle
                            aria-controls="note-actions" aria-expanded="false">Note actions</button>
                    <div id="note-actions" class="dropdown-menu dropdown-menu-end end-0 top-100"
                         hidden atom:click-outside="hide">
                        <a class="dropdown-item" href="/" atom:navigate>Write a note</a>
                        <a class="dropdown-item" href="/archive" atom:navigate>View saved notes</a>
                    </div>
                </div>
            </div>
        </nav>
        <main class="page-wrapper">
            <div class="page-header">
                <div class="container-xl">
                    <h1 class="page-title">{{ $title }}</h1>
                </div>
            </div>
            <div class="page-body">
                <div class="container-xl">
                    @if (session("savedNotice"))
                        <div id="{{ session("savedNotice") }}" class="alert alert-success save-notice" role="status" atom:transition atom:remove-after="5000" atom:click-outside="remove"><span>Note saved.</span></div>
                    @endif
                    @if ($title === "Field notes")
                        @atom
                            <Form method="post" action="/" submit="save" class="card">
                                <input type="hidden" name="_token" :value="csrf_token()" />
                                <div class="card-body">
                                    <button type="button" class="btn btn-link px-0" atom:show
                                            aria-controls="note-help" aria-expanded="false">Writing tips</button>
                                    <div id="note-help" class="mb-2" hidden atom:click-outside="hide">
                                        <small>Include the location and what you observed.</small>
                                    </div>
                                    <TextAreaField name="note" label="Note" aria-label="Note" rows="3" required
                                                   :value="$note ?? ''" :model="$validation ?? null" errorRole="alert" />
                                </div>
                                <div class="card-footer">
                                    <Button type="submit" variant="primary">Save note</Button>
                                </div>
                            </Form>
                        @endatom
                    @elseif (empty(session("notes", [])))
                        <p>No saved notes yet.</p>
                    @else
                        <ul class="list-group">
                            @foreach (session("notes", []) as $savedNote)
                                <li class="list-group-item">{{ $savedNote }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </main>
    </div>
</body>
</html>
