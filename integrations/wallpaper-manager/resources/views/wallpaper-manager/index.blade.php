<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">
    <title>Wallpaper Manager</title>

    <style>
        * { box-sizing: border-box; }
        body {
            font: 15px system-ui, sans-serif;
            background: #f4f6fa;
            color: #263448;
            margin: 0;
        }
        header {
            background: #172d45;
            color: white;
            padding: 22px;
        }
        header a { color: white; }
        main {
            max-width: 1200px;
            margin: auto;
            padding: 24px;
        }
        section, article {
            background: white;
            border: 1px solid #dce2eb;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 18px;
        }
        h1, h2, h3 { margin-top: 0; }
        button, .button, select, input {
            font: inherit;
            padding: 9px 12px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
        }
        button, .button {
            background: #fff;
            color: #263448;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .primary {
            background: #205c99;
            color: white;
            border-color: #205c99;
        }
        .row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }
        .grid {
            display: grid;
            grid-template-columns:
                repeat(auto-fit,minmax(280px,1fr));
            gap: 16px;
        }
        .preview {
            width: 100%;
            max-height: 240px;
            object-fit: contain;
            background: #edf1f6;
            border-radius: 6px;
        }
        .protected {
            color: #167045;
            font-weight: bold;
        }
        .notice {
            padding: 14px;
            background: #eaf1fb;
            margin-bottom: 16px;
        }
        .error {
            color: #a52828;
            background: #fff0f0;
        }
        .muted { color: #64748b; }
        form { margin: 8px 0; }
        input[type=file] {
            max-width: 100%;
        }
    </style>
</head>
<body>

<header>
    <a href="{{ url('/dashboard') }}">
        &larr; FSPBX Dashboard
    </a>
    <h1>Wallpaper Manager</h1>
    <div>{{ $domainName }}</div>
</header>

<main>

    <section class="row">
        <a class="button {{ $scope === 'domain' ? 'primary' : '' }}"
           href="{{ route('wallpaper-manager.index', ['scope'=>'domain']) }}">
            Customer Wallpapers
        </a>

        <a class="button {{ $scope === 'global' ? 'primary' : '' }}"
           href="{{ route('wallpaper-manager.index', ['scope'=>'global']) }}">
            Global Wallpapers
        </a>
    </section>

    @if(session('status'))
        <div class="notice">{{ session('status') }}</div>
    @endif

    @if($errors->any())
        <div class="notice error">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <section>
        <h2>Wallpaper Library</h2>

        <form method="GET"
              action="{{ route('wallpaper-manager.index') }}">
            <input type="hidden"
                   name="scope" value="{{ $scope }}">

            <select name="library">
                @foreach($libraries as $item)
                    <option value="{{ $item->library_uuid }}"
                        @selected($library && $library->library_uuid === $item->library_uuid)>
                        {{ $item->name }}
                    </option>
                @endforeach
            </select>

            <button type="submit">Open Library</button>
        </form>

        <form method="POST"
              action="{{ route('wallpaper-manager.action') }}">
            @csrf
            <input type="hidden" name="scope"
                   value="{{ $scope }}">
            <input type="hidden" name="action"
                   value="create">

            <input name="name" required maxlength="150"
                   placeholder="New library name">

            <button class="primary">
                Create Library
            </button>
        </form>
    </section>

    <section>
        <h2>Phone Inventory</h2>

        <div class="row">
            <span>Total: <b>{{ $inventory['total'] }}</b></span>
            <span>Identified: <b>{{ $inventory['identified'] }}</b></span>
            <span>Unknown: <b>{{ $inventory['unknown'] }}</b></span>
            <span>No display: <b>{{ $inventory['no_display'] }}</b></span>
        </div>

        <p>Required resolutions:
            <b>{{ count($inventory['resolutions']) }}</b>
        </p>

        <a class="button"
           href="{{ request()->fullUrl() }}">
            Rescan Inventory
        </a>
    </section>

    @if($library)

    <section>
        <h2>Master Image — {{ $library->name }}</h2>

        @if($library->master_path)
            @php
                $masterUrl = $service->publicUrl(
                    $library->master_path, $baseUrl
                );
            @endphp

            <img class="preview" src="{{ $masterUrl }}"
                 alt="Master wallpaper">

            <p>
                {{ $library->master_width }}
                ×
                {{ $library->master_height }}
            </p>

            <div class="row">
                <button type="button"
                    data-copy="{{ $masterUrl }}">
                    Copy URL
                </button>

                <a class="button" href="{{ $masterUrl }}"
                   target="_blank" rel="noopener noreferrer">
                    View Image
                </a>
            </div>
        @endif

        <form method="POST"
              enctype="multipart/form-data"
              action="{{ route('wallpaper-manager.action') }}">
            @csrf
            <input type="hidden" name="scope"
                   value="{{ $scope }}">
            <input type="hidden" name="library"
                   value="{{ $library->library_uuid }}">
            <input type="hidden" name="action"
                   value="master">

            <input type="file" name="image"
                   accept="image/png,image/jpeg" required>

            <button class="primary">
                Upload / Replace Master
            </button>
        </form>

        <form method="POST"
              action="{{ route('wallpaper-manager.action') }}">
            @csrf
            <input type="hidden" name="scope"
                   value="{{ $scope }}">
            <input type="hidden" name="library"
                   value="{{ $library->library_uuid }}">
            <input type="hidden" name="action"
                   value="resize_mode">

            <select name="resize_mode">
                @foreach(['fit','crop','stretch'] as $mode)
                    <option value="{{ $mode }}"
                        @selected($library->resize_mode === $mode)>
                        {{ ucfirst($mode) }}
                    </option>
                @endforeach
            </select>

            <button>Save Resize Mode</button>
        </form>

        <p class="muted">
            Master replacement does not overwrite
            custom images.
        </p>
    </section>

    <section>
        <h2>Resolution Manager</h2>

        <form method="POST"
              action="{{ route('wallpaper-manager.action') }}">
            @csrf
            <input type="hidden" name="scope"
                   value="{{ $scope }}">
            <input type="hidden" name="library"
                   value="{{ $library->library_uuid }}">
            <input type="hidden" name="action"
                   value="generate_all">

            <button class="primary">
                Regenerate Required Sizes
            </button>
        </form>

        <div class="grid">
        @foreach($sizes as $key => $size)

            @php
                $variant = $variants->get($key);
                $path = $variant?->activePath();
                $imageUrl = $path
                    ? $service->publicUrl($path, $baseUrl)
                    : null;
            @endphp

            <article>
                <h3>
                    {{ $size['width'] }}
                    ×
                    {{ $size['height'] }}
                </h3>

                <p>{{ $size['quantity'] }} configured phones</p>

                @if($imageUrl)
                    <img class="preview"
                         src="{{ $imageUrl }}"
                         alt="Wallpaper preview">

                    <p class="{{ $variant->custom_enabled ? 'protected' : 'muted' }}">
                        {{ $variant->custom_enabled
                            ? 'Custom — Protected'
                            : 'Automatically Generated' }}
                    </p>

                    <div class="row">
                        <button type="button"
                                data-copy="{{ $imageUrl }}">
                            Copy URL
                        </button>

                        <a class="button"
                           href="{{ $imageUrl }}"
                           target="_blank"
                           rel="noopener noreferrer">
                            View
                        </a>

                        <a class="button"
                           href="{{ $imageUrl }}" download>
                            Download
                        </a>
                    </div>
                @else
                    <p class="muted">Not generated</p>
                @endif

                <form method="POST"
                      enctype="multipart/form-data"
                      action="{{ route('wallpaper-manager.action') }}">
                    @csrf
                    <input type="hidden" name="scope"
                           value="{{ $scope }}">
                    <input type="hidden" name="library"
                           value="{{ $library->library_uuid }}">
                    <input type="hidden" name="width"
                           value="{{ $size['width'] }}">
                    <input type="hidden" name="height"
                           value="{{ $size['height'] }}">

                    <input type="file" name="image"
                           accept="image/png,image/jpeg"
                           required>

                    <button name="action" value="custom">
                        Upload Custom Image
                    </button>
                </form>

                <form method="POST"
                      action="{{ route('wallpaper-manager.action') }}">
                    @csrf
                    <input type="hidden" name="scope"
                           value="{{ $scope }}">
                    <input type="hidden" name="library"
                           value="{{ $library->library_uuid }}">
                    <input type="hidden" name="width"
                           value="{{ $size['width'] }}">
                    <input type="hidden" name="height"
                           value="{{ $size['height'] }}">

                    @if(!$variant?->custom_enabled)
                        <button name="action" value="generate">
                            Generate
                        </button>
                    @endif

                    @if($variant?->custom_enabled)
                        <button name="action" value="revert">
                            Revert to Master
                        </button>
                    @elseif($variant?->custom_path)
                        <button name="action" value="restore">
                            Restore Custom
                        </button>
                    @endif
                </form>
            </article>

        @endforeach
        </div>

        <h3>Generate Custom Resolution</h3>

        <form method="POST"
              action="{{ route('wallpaper-manager.action') }}">
            @csrf
            <input type="hidden" name="scope"
                   value="{{ $scope }}">
            <input type="hidden" name="library"
                   value="{{ $library->library_uuid }}">
            <input type="hidden" name="action"
                   value="generate">

            <input type="number" name="width"
                   min="1" max="4096" required
                   placeholder="Width">

            <input type="number" name="height"
                   min="1" max="4096" required
                   placeholder="Height">

            <button>Generate Size</button>
        </form>
    </section>

    @endif

    <p class="muted">
        Wallpaper Manager — Pilot Release.
        Automatic phone provisioning is not yet enabled.
    </p>

</main>

<script>
document.querySelectorAll('[data-copy]').forEach(button => {
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(
                button.dataset.copy
            );
            button.textContent = 'Copied!';
            setTimeout(() => {
                button.textContent = 'Copy URL';
            }, 1500);
        } catch (error) {
            window.prompt(
                'Copy this image URL:',
                button.dataset.copy
            );
        }
    });
});
</script>

</body>
</html>
