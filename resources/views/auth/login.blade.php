@extends('layouts.app')
@section('content')
    @php
        $loginContext = $loginContext ?? 'user';
        $loginHeading = $loginHeading ?? 'Welcome back,';
        $loginSubheading = $loginSubheading ?? 'Sign in to your Account';
        $loginButtonText = $loginButtonText ?? trans('global.login');
        $isAdminLogin = $loginContext === 'admin';
    @endphp
    @if (! $isAdminLogin)
        <main class="reader-login-shell">
            <section class="reader-login-hero" aria-label="Yukan Faith Magazine">
                <img src="{{ \App\Support\VersionedAsset::url('images/mag.jpg') }}" alt="Yukan Faith Magazine" class="reader-login-hero-image">
                <div class="reader-login-hero-overlay"></div>
                <div class="reader-login-hero-content">
                    <a href="{{ route('home') }}" class="reader-login-brand" aria-label="Yukan Faith Magazine home">
                        <img src="{{ \App\Support\VersionedAsset::url('uploads/yukan.png') }}" alt="Yukan Faith Magazine">
                    </a>
                    <p>Digital magazine access</p>
                    <h1>Read inspiring stories and continue your subscription.</h1>
                </div>
            </section>

            <section class="reader-login-panel">
                <div class="reader-login-card">
                    <div class="reader-login-header">
                        <img src="{{ \App\Support\VersionedAsset::url('uploads/yukan.png') }}" alt="Yukan Faith Magazine" class="reader-login-logo">
                        <p class="reader-login-eyebrow">Member login</p>
                        <h2>{{ $loginHeading }}</h2>
                        <p>{{ $loginSubheading }}</p>
                    </div>

                    @if (session('message'))
                        <div class="alert alert-info" role="alert">
                            {{ session('message') }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('login') }}" class="reader-login-form">
                        @csrf
                        <input type="hidden" name="login_context" value="{{ $loginContext }}">

                        <div class="reader-form-field">
                            <label for="email">{{ trans('global.login_email') }}</label>
                            <div class="reader-field-control">
                                <i class="fi fi-rr-at"></i>
                                <input id="email" name="email" type="email"
                                    class="{{ $errors->has('email') ? 'is-invalid' : '' }}" required
                                    autocomplete="email" autofocus placeholder="name@example.com"
                                    value="{{ old('email', null) }}">
                            </div>

                            @if ($errors->has('email'))
                                <div class="invalid-feedback d-block">
                                    {{ $errors->first('email') }}
                                </div>
                            @endif
                        </div>

                        <div class="reader-form-field">
                            <label for="password">{{ trans('global.login_password') }}</label>
                            <div class="reader-field-control">
                                <i class="fi fi-rr-fingerprint"></i>
                                <input id="password" name="password" type="password"
                                    class="{{ $errors->has('password') ? 'is-invalid' : '' }}" required
                                    placeholder="Enter your password">
                                <button type="button" aria-label="Show password" aria-pressed="false" onclick="const input=document.getElementById('password'); const visible=input.type==='password'; input.type=visible?'text':'password'; this.setAttribute('aria-pressed',String(visible)); this.setAttribute('aria-label',visible?'Hide password':'Show password');" style="border:0;background:transparent;cursor:pointer;padding:10px"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" color="currentColor" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
    <path d="M6.43385 6.51953C4.22009 7.89049 2.93281 9.86457 2.31858 11.0339C2.10621 11.4382 2.00003 11.6403 2 12.0082C1.99997 12.3761 2.10584 12.5777 2.3176 12.981C3.32862 14.9066 6.16702 19.0195 11.9669 19.0195C14.2454 19.0195 16.0669 18.3848 17.5 17.4972" stroke-linejoin="round"></path>
    <path d="M9.87868 9.87868C9.33579 10.4216 9 11.1716 9 12C9 13.6569 10.3431 15 12 15C12.8284 15 13.5784 14.6642 14.1213 14.1213"></path>
    <path d="M2 2L22 22" stroke-linejoin="round"></path>
    <path d="M10 5.14847C10.5934 5.05255 11.224 5 11.8936 5C17.7747 5 20.6528 9.05385 21.6779 10.9517C21.8927 11.3492 22 11.548 22 11.9106C22 12.2733 21.8921 12.4727 21.6765 12.8717C21.3678 13.4428 20.8916 14.2085 20.2167 15" stroke-linejoin="round"></path>
</svg></button>
                            </div>

                            @if ($errors->has('password'))
                                <div class="invalid-feedback d-block">
                                    {{ $errors->first('password') }}
                                </div>
                            @endif
                        </div>

                        <div class="reader-login-options">
                            <label class="reader-remember" for="remember">
                                <input name="remember" type="checkbox" id="remember">
                                <span>{{ trans('global.remember_me') }}</span>
                            </label>

                            @if (Route::has('password.request'))
                                <a href="{{ route('password.request') }}">{{ trans('global.forgot_password') }}</a>
                            @endif
                        </div>

                        <button type="submit" class="reader-login-submit">
                            {{ $loginButtonText }}
                        </button>
                    </form>

                    @if (Route::has('register'))
                        <p class="reader-login-alt">
                            New to Yukan Faith Magazine?
                            <a href="{{ route('register') }}">Create an account</a>
                        </p>
                    @endif

                    <!-- <p class="reader-login-alt reader-login-muted">
                        <a href="{{ route('admin.login') }}">Admin login</a>
                    </p> -->
                </div>
            </section>
        </main>

        <style>
            @import url('https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;500;600;700;800&display=swap');
            @import url('https://cdn-uicons.flaticon.com/uicons-regular-rounded/css/uicons-regular-rounded.css');

            body {
                font-family: 'Manrope', sans-serif;
                background: #fbfaf8;
            }

            .container-fluid {
                padding: 0;
            }

            .reader-login-shell {
                display: grid;
                grid-template-columns: minmax(0, 1.08fr) minmax(420px, .92fr);
                min-height: 100vh;
                background: #fbfaf8;
            }

            .reader-login-hero {
                position: relative;
                min-height: 100vh;
                overflow: hidden;
                background: #291816;
            }

            .reader-login-hero-image {
                width: 100%;
                height: 100%;
                min-height: 100vh;
                object-fit: cover;
                display: block;
            }

            .reader-login-hero-overlay {
                position: absolute;
                inset: 0;
                background: linear-gradient(90deg, rgba(31, 18, 16, .88), rgba(31, 18, 16, .5) 52%, rgba(31, 18, 16, .2));
            }

            .reader-login-hero-content {
                position: absolute;
                left: clamp(28px, 6vw, 80px);
                right: clamp(28px, 8vw, 96px);
                bottom: 150px;
                color: #fff;
                max-width: 640px;
            }

            .reader-login-brand {
                display: inline-flex;
                align-items: center;
                background: rgba(255, 255, 255, .92);
                padding: 14px 18px;
                border-radius: 0px;
                margin-bottom: 36px;
            }

            .reader-login-brand img,
            .reader-login-logo {
                display: block;
                width: 128px;
                height: auto;
            }

            .reader-login-hero-content p,
            .reader-login-eyebrow {
                margin: 0 0 12px;
                color: #e78b3b;
                font-size: 14px;
                font-weight: 600;
                letter-spacing: 0;
                text-transform: uppercase;
            }

            .reader-login-hero-content p {
                color: #e88b3b;
font-size: 17px;

            }

            .reader-login-hero-content h1 {
                margin: 0;
    /* max-width: 560px; */
    color: #fff;
    font-size: clamp(34px, 5vw, 64px);
    line-height: 1.1;
    font-weight: 600;
    letter-spacing: -1.3px;
            }

            .reader-login-panel {
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 100vh;
                padding: 48px;
                background: linear-gradient(180deg, rgba(255, 255, 255, .92), rgba(251, 250, 248, .96)), #fbfaf8;
            }

            .reader-login-card {
                width: min(100%, 440px);
            }

            .reader-login-header {
                margin-bottom: 28px;
            }

            .reader-login-logo {
                margin-bottom: 34px;
            }

            .reader-login-header h2 {
                    margin: 0 0 10px;
    text-transform: capitalize;
    color: #213f61;
    font-size: 34px;
    line-height: 1.12;
    font-weight: 600;
    letter-spacing: 0;
            }

            .reader-login-header p:not(.reader-login-eyebrow) {
                margin: 0;
                color: #536477;
                font-size: 15px;
                line-height: 1.7;
            }

            .reader-login-form {
                display: grid;
                gap: 18px;
            }

            .reader-form-field label {
                display: block;
                margin-bottom: 8px;
                color: #2d2623;
                font-size: 14px;
                font-weight: 600;
            }

            .reader-field-control {
                display: flex;
                align-items: center;
                gap: 12px;
                min-height: 56px;
                padding: 0 16px;
                border: 1px solid #e1d7d2;
                border-radius: 0px;
                background: #fff;
                transition: border-color .2s ease, box-shadow .2s ease;
            }

            .reader-field-control:focus-within {
                border-color: #213f61;
                box-shadow: 0 0 0 4px rgba(142, 45, 38, .12);
            }

            .reader-field-control i {
                color: #213f61;
                font-size: 18px;
                line-height: 1;
            }

            .reader-field-control input {
                width: 100%;
                min-width: 0;
                border: 0;
                outline: 0;
                background: transparent;
                color: #201918;
                font-size: 15px;
                font-weight: 600;
            }

            .reader-field-control input::placeholder {
                color: #a99d97;
                font-weight: 500;
            }

            .reader-login-options {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 14px;
                margin: 2px 0 4px;
                flex-wrap: wrap;
            }

            .reader-remember {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                margin: 0;
                color: #625852;
                font-size: 14px;
                font-weight: 500;
                cursor: pointer;
            }

            .reader-remember input {
                accent-color: #213f61;
            }

            .reader-login-options a,
            .reader-login-alt a {
                color: #213f61;
                font-size: 14px;
                font-weight: 600;
                text-decoration: none;
            }

            .reader-login-options a:hover,
            .reader-login-alt a:hover {
                text-decoration: underline;
            }

            .reader-login-submit {
                /* min-height: 56px; */
                border: 1px solid #213f61;
                /* border-radius: 8px; */
    background: #213f61;
    padding: 12px 20px;
    color: #fff;
    font-size: 14px;
text-transform: uppercase;
letter-spacing: 1px;
    font-weight: 600;
                cursor: pointer;
                transition: background .2s ease, color .2s ease, transform .2s ease;
            }

            .reader-login-submit:hover,
            .reader-login-submit:focus {
                    background: #e78b3b;
    color: #ffffff;
    transform: translateY(-1px);
    outline: 0;
    border-color: #e78b3b;
            }

            .reader-login-alt {
                margin: 22px 0 0;
                color: #536477;
                font-size: 14px;
                font-weight: 600;
                text-align: center;
            }

            .reader-login-muted {
                margin-top: 12px;
            }

            @media (max-width: 991.98px) {
                .reader-login-shell {
                    grid-template-columns: 1fr;
                }

                .reader-login-hero,
                .reader-login-hero-image {
                    min-height: 340px;
                }

                .reader-login-hero-content {
                    bottom: 34px;
                }

                .reader-login-panel {
                    min-height: auto;
                    padding: 42px 24px 56px;
                }
            }

            @media (max-width: 575.98px) {
                .reader-login-hero,
                .reader-login-hero-image {
                    min-height: 260px;
                }

                .reader-login-brand {
                    margin-bottom: 22px;
                    padding: 10px 12px;
                }

                .reader-login-brand img,
                .reader-login-logo {
                    width: 104px;
                }

                .reader-login-hero-content h1 {
                    font-size: 30px;
                }

                .reader-login-panel {
                    padding: 32px 18px 44px;
                }

                .reader-login-header h2 {
                    font-size: 28px;
                }
            }
        </style>
    @else
    <div class="row ">
        <div class="col-md-7 vid">
            <div class="video-container">
                 <img src="{{ \App\Support\VersionedAsset::url('images/mag.jpg') }}" alt="Background Image" class="background-image">

             </div>
        </div>
        <div class="col-md-5 login ">
            <div class="row">
                <div class="card col-lg-7 bg_bl">
                    <div class="card-body p-4">
                        <p class="cn1z"><img class="w_100" src="{{ \App\Support\VersionedAsset::url('css/img/sims1.png') }}" alt=""> </p>
                        <!-- <h1>{{ trans('panel.site_title') }}</h1> -->
                        <div class="in_tex">
                            <p class="p_1">{{ $loginHeading }}</p>
                            <p class="p_2">{{ $loginSubheading }}</p>
                        </div>
                        <!-- {{ trans('global.login') }} -->
                        @if (session('message'))
                            <div class="alert alert-info" role="alert">
                                {{ session('message') }}
                            </div>
                        @endif

                        <form method="POST" action="{{ route('login') }}">
                            @csrf
                            <input type="hidden" name="login_context" value="{{ $loginContext }}">

                            <div class="input-group mb-3">
                                <div class="input-group-prepend">
                                    <span class="input-group-text">
                                        <i class="fi fi-rr-at"></i>
                                    </span>
                                </div>

                                <input id="email" name="email" type="text"
                                    class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" required
                                    autocomplete="email" autofocus placeholder="{{ trans('global.login_email') }}"
                                    value="{{ old('email', null) }}">

                                @if ($errors->has('email'))
                                    <div class="invalid-feedback">
                                        {{ $errors->first('email') }}
                                    </div>
                                @endif
                            </div>

                            <div class="input-group mb-3">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fi fi-rr-fingerprint"></i></span>
                                </div>

                                <input id="password" name="password" type="password"
                                    class="form-control{{ $errors->has('password') ? ' is-invalid' : '' }}" required
                                    placeholder="{{ trans('global.login_password') }}">

                                @if ($errors->has('password'))
                                    <div class="invalid-feedback">
                                        {{ $errors->first('password') }}
                                    </div>
                                @endif
                            </div>

                            <div class="input-group mb-4">
                                <div class="form-check checkbox cnal">
                                    <input class="form-check-input" name="remember" type="checkbox" id="remember"
                                        style="vertical-align: middle;" />
                                    <label class="form-check-label texlb" for="remember" style="vertical-align: middle;">
                                        {{ trans('global.remember_me') }}
                                    </label>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-12 tc">
                                    <button type="submit" class="btn btn-primary px-4">
                                        {{ $loginButtonText }}
                                    </button>
                                </div>
                                <!-- <div class="col-6 text-right">
                                    @if (Route::has('password.request'))
    <a class="btn btn-link px-0" href="{{ route('password.request') }}">
                                            {{ trans('global.forgot_password') }}
                                        </a><br>
    @endif

                                </div> -->
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>


    </div>

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Manrope:wght@200;300;400;500;600;700;800&display=swap');
        @import url('https://cdn-uicons.flaticon.com/uicons-regular-rounded/css/uicons-regular-rounded.css');

        @import url('https://cdn-uicons.flaticon.com/uicons-solid-rounded/css/uicons-solid-rounded.css');

        @import url('https://cdn-uicons.flaticon.com/uicons-bold-rounded/css/uicons-bold-rounded.css');

        body {
            font-family: 'Manrope', sans-serif;
        }

        .logo {
            width: 40%;
            margin: 38% auto 6% auto;
        }

        .btn-primary.focus,
        .btn-primary:focus {
            box-shadow: 0 0 0 .2rem rgba(65, 181, 222, 0);
        }

        .logo img {
            width: 100%;
        }

        .cn1z {
            font-size: 18px;
            font-weight: 800;
            margin-left: 0px;
            /* margin-top: 20px; */
            color: #2b68e8;
            /* background: #dfebf5; */
            /* padding: 20px 30px; */
            border-radius: 10px;
            text-align: center;
            margin-bottom: 30px;
            /* position: absolute; */
            /* right: 157px; */
            width: 100%;
            overflow: hidden;
            margin-top: 20px;
        }

        .w_100 {
            width: 100%;
        }

        .bg_bl {
            background: #fff;
            /* width: 50%; */
            margin: 23% auto;
            /* min-height: 400px; */
            padding-top: 10px;
            padding-bottom: 30px;
            box-shadow: 0px 12px 23px 0px rgba(112, 112, 112, 0.04);
            height: calc(100% - 30px);
            border: 0px;
        }

        .texlb {
            vertical-align: middle;
            font-size: 12px;
            /* margin-bottom: 2px; */
            /* font-weight: 800; */
        }

        .cnal {
            /* text-align: center; */
            margin: 0px auto;
        }

        .in_tex {
            margin-top: 60px;
            text-align: center;
        }

        .tc {
            text-align: center;
        }

        .p_1 {
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            margin-bottom: 1px;
        }

        .p_2 {
            font-size: 16px;
            text-transform: uppercase;
            font-weight: 600;
        }

        .vid {
            background: #d7d5cf;
            min-height: 100vh;
            overflow: hidden;
        }

        .login {
            background: #f4f5f9;
            min-height: 100vh;
        }

        .form-control {
            border-radius: 0px;
            background: transparent;
            border-bottom: 1px solid #f0f1f5;
            color: #000;
            height: 56px;
            /* border: 1px; */
            border: 1px solid #949497;
            color: #404040;
            border-left: 0px;
        }

        .input-group-text {
            /* display: -ms-flexbox; */
            border: 1px solid #949497;
            border-radius: 0;
            padding: 8px 12px;
        }

        .mr10 {
            margin-right: 10px;
            display: block;
            float: left;
            margin-top: 2px;
        }

        .form-control:hover,
        .form-control:focus,
        .form-control.active {
            box-shadow: none;
            /* background: #fff; */
            color: #020202;
        }

        .video-container video {
            min-width: 100%;
            min-height: 100%;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translateX(-50%) translateY(-50%);
        }

        .btn-primary:hover {
    color: #ffffff;
    background-color: #e89145 !important;
            border-color: #e89145;
        }

        .btn-primary {
            color: #fff;
                background-color: {{ $isAdminLogin ? '#1f2937' : '#8e2d26' }};
    border-color: {{ $isAdminLogin ? '#1f2937' : '#8e2d26' }};
    border: 2px solid {{ $isAdminLogin ? '#1f2937' : '#8e2d26' }};
            font-weight: 800;
        }

        /* Just styling the content of the div, the *magic* in the previous rules */
        .video-container .caption {
            z-index: 1;
            position: relative;
            text-align: center;
            color: #dc0000;
            padding: 10px;
        }

        .card {

            border-radius: 0px;
        }

        @media (max-width: 767.98px) {

            .bg_bl {

                margin: 5% auto;

            }

            .logo {
                width: 68%;
                margin: 11% auto 6% auto;
            }

            .vid {
                background: #d7d5cf;
                min-height: 5vh;
                overflow: hidden;
            }
        }

		 .form-control:focus{
    color: #5c6873;
    background-color: #fff;
    border-color: #8e352f6e !important;
 }
 .btn-primary:not(:disabled):not(.disabled).active, .btn-primary:not(:disabled):not(.disabled):active, .show>.btn-primary.dropdown-toggle {
    color: #fff;
    background-color: {{ $isAdminLogin ? '#1f2937' : '#8e2d26' }};
    border-color: {{ $isAdminLogin ? '#1f2937' : '#8e2d26' }};
}

button.btn.btn-primary.px-4 {
    font-size: 15px;
    text-transform: uppercase;
    font-weight: 500;
    background-color: #1e3a5f;
    padding: 12px 16px;
}
  </style>
    @endif
@endsection
