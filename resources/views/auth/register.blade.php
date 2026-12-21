@extends('layouts.app')

@section('content')
<main class="register-page">
    <section class="register-shell">
        <div class="register-media">
            <img src="{{ \App\Support\VersionedAsset::url('images/mag.jpg') }}" alt="Yukan Faith Magazine">
            <div class="register-media-copy">
                <span>Yukan Faith Magazine</span>
                <h1>Create your reading account</h1>
                <p>Join the community and access articles, subscriptions, and the magazine reader from one dashboard.</p>
            </div>
        </div>

        <div class="register-form-wrap">
            <div class="register-form-card">
                <div class="mb-4">
                    <p class="text-uppercase text-muted  small mb-2">Start reading</p>
                    <h2 class=" mb-2">Register</h2>
                    <p class="text-muted mb-0">Use your details below to create a secure account.</p>
                </div>

                <form method="POST" action="{{ route('register') }}">
                    @csrf

                    <div class="mb-3">
                        <label for="name" class="form-label ">Name</label>
                        <input id="name" type="text" class="form-control form-control-lg @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" required autocomplete="name" autofocus>

                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label ">Email address</label>
                        <input id="email" type="email" class="form-control form-control-lg @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required autocomplete="email">

                        @error('email')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label ">Password</label>
                        <div class="password-control"><input id="password" type="password" class="form-control form-control-lg @error('password') is-invalid @enderror" name="password" required autocomplete="new-password"><button type="button" class="password-toggle" data-password-target="password" aria-label="Show password" aria-pressed="false"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" color="currentColor" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
    <path d="M19.439 15.439C20.3636 14.5212 21.0775 13.6091 21.544 12.955C21.848 12.5287 22 12.3155 22 12C22 11.6845 21.848 11.4713 21.544 11.045C20.1779 9.12944 16.6892 5 12 5C11.0922 5 10.2294 5.15476 9.41827 5.41827M6.74742 6.74742C4.73118 8.1072 3.24215 9.94266 2.45604 11.045C2.15201 11.4713 2 11.6845 2 12C2 12.3155 2.15201 12.5287 2.45604 12.955C3.8221 14.8706 7.31078 19 12 19C13.9908 19 15.7651 18.2557 17.2526 17.2526" stroke-linejoin="round"></path>
    <path d="M9.85786 10C9.32783 10.53 9 11.2623 9 12.0711C9 13.6887 10.3113 15 11.9289 15C12.7377 15 13.47 14.6722 14 14.1421"></path>
    <path d="M3 3L21 21" stroke-linejoin="round"></path>
</svg></button></div>
                        <small class="form-text text-muted">Use at least 6 characters, including uppercase and lowercase letters.</small>

                        @error('password')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label for="password-confirm" class="form-label ">Confirm password</label>
                        <div class="password-control"><input id="password-confirm" type="password" class="form-control form-control-lg" name="password_confirmation" required autocomplete="new-password"><button type="button" class="password-toggle" data-password-target="password-confirm" aria-label="Show password" aria-pressed="false"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" color="currentColor" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
    <path d="M19.439 15.439C20.3636 14.5212 21.0775 13.6091 21.544 12.955C21.848 12.5287 22 12.3155 22 12C22 11.6845 21.848 11.4713 21.544 11.045C20.1779 9.12944 16.6892 5 12 5C11.0922 5 10.2294 5.15476 9.41827 5.41827M6.74742 6.74742C4.73118 8.1072 3.24215 9.94266 2.45604 11.045C2.15201 11.4713 2 11.6845 2 12C2 12.3155 2.15201 12.5287 2.45604 12.955C3.8221 14.8706 7.31078 19 12 19C13.9908 19 15.7651 18.2557 17.2526 17.2526" stroke-linejoin="round"></path>
    <path d="M9.85786 10C9.32783 10.53 9 11.2623 9 12.0711C9 13.6887 10.3113 15 11.9289 15C12.7377 15 13.47 14.6722 14 14.1421"></path>
    <path d="M3 3L21 21" stroke-linejoin="round"></path>
</svg></button></div>
                    </div>

                    <button type="submit" class="btn btn-dark btn-lg w-100">
                        Create Account
                    </button>

                    <p class="text-center text-muted mt-4 mb-0">
                        Already have an account?
                        <a href="{{ route('login') }}" class="font-weight-bold text-dark">Login</a>
                    </p>
                </form>
            </div>
        </div>
    </section>
</main>
<script>document.querySelectorAll('[data-password-target]').forEach(function(button) { button.addEventListener('click', function() { const input = document.getElementById(button.dataset.passwordTarget); const visible = input.type === 'password'; input.type = visible ? 'text' : 'password'; button.setAttribute('aria-pressed', String(visible)); button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password'); }); });</script>
@endsection

@section('styles')
<style>
    .password-control { position: relative; }
    .password-control input { padding-right: 50px; }
    .password-toggle { position: absolute; right: 4px; top: 50%; transform: translateY(-50%); border: 0; background: transparent; padding: 10px; cursor: pointer; }
    .container-fluid {
        padding: 0;
    }

    .register-page {
        background: #f7f5f2;
        /* padding: 48px 0; */
        /* min-height: 100vh; */
    }

    .register-shell {
        width: 100%;
        margin: 0 auto;
        display: grid;
        grid-template-columns: minmax(0, 1.05fr) minmax(360px, 0.95fr);
        min-height: 100vh;
        background: #fff;
        /* border: 1px solid #e7e0dc; */
        border-radius: 0px;
        overflow: hidden;
    }
label.form-label {
    display: block;
    margin-bottom: 8px;
    color: #2d2623;
    font-size: 14px;
    font-weight: 600;
}

.register-form-card p.text-muted.text-uppercase {
    margin: 0 0 12px;
    color: #e78b3b !important;
    font-size: 14px;
    font-weight: 600;
    letter-spacing: 0;
    text-transform: uppercase;
}
.register-form-card h2 {
       margin: 0 0 10px;
    text-transform: capitalize;
    color: #213f61;
    font-size: 34px;
    line-height: 1.12;
    font-weight: 600;
    letter-spacing: 0;
    /* margin: 0 0 10px; */
}
    .register-media {
        position: relative;
        min-height: 520px;
        background: #231b19;
    }

    .register-media img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
        opacity: .84;
    }

    .register-media::after {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(180deg, rgba(0, 0, 0, .12), rgba(0, 0, 0, .68));
    }

    .register-media-copy {
        position: absolute;
        left: 36px;
        right: 36px;
        bottom: 200px;
        z-index: 1;
        color: #fff;
    }

    .register-media-copy span {
            display: block;
    font-size: 17px;
    color: #E89145;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0;
    margin-bottom: 10px;
    }

    .register-media-copy h1 {
            font-size: 35px;
    line-height: 1.08;
    font-weight: 600;
    text-transform: capitalize;
    margin-bottom: 14px;
    }

p.text-center.text-muted.mt-4.mb-0 {
    font-weight: 600;
    font-size: 14px;
}

    .register-media-copy p {
        max-width: 520px;
        margin: 0;
        color: rgba(255, 255, 255, .86);
        font-size: 16px;
    }

    .register-form-wrap {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 40px;
    }

    .register-form-card {
        width: 100%;
        max-width: 430px;
    }

.register-form-card button.btn.btn-lg.w-100{
    background: #213f61;
    padding: 12px 20px;
    color: #fff;
border-radius: 0px;
letter-spacing: 1px;
    font-size: 14px;
    font-weight: 600;
    text-transform: uppercase;
}

    .register-form-card .form-control {
        border: 1px solid #213f61;
        border-radius: 0px;
        min-height: 52px;
    }

    .register-form-card .form-control:focus {
        border-color: #213f61;
        /* box-shadow: 0 0 0 .2rem rgba(142, 45, 38, .12); */
    }

    @media (max-width: 991.98px) {
        .register-shell {
            grid-template-columns: 1fr;
        }

        .register-media {
            min-height: 360px;
        }
    }

    @media (max-width: 575.98px) {
        .register-page {
            padding: 24px 0;
        }

        .register-shell {
            width: calc(100% - 20px);
        }

        .register-form-wrap {
            padding: 28px 20px;
        }

        .register-media-copy {
            left: 22px;
            right: 22px;
            bottom: 24px;
        }

        .register-media-copy h1 {
            font-size: 31px;
        }
    }
</style>
@endsection
