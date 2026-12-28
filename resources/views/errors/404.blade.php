@extends('layouts.main')

@section('title', 'Page Not Found | ' . \App\Support\StorefrontSettings::resolve()['siteName'])
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="nb-not-found" aria-labelledby="nb-not-found-title">
        <div class="nb-not-found__card">
            <div class="nb-not-found__badge">Error 404</div>

            <div class="nb-not-found__art" aria-hidden="true">
                <svg class="nb-not-found__deco nb-not-found__deco--left" width="52" height="34" viewBox="0 0 52 34" fill="none">
                    <path d="M12 30H42C46.4 30 50 26.4 50 22C50 17.8 46.8 14.4 42.7 14C41.3 6.6 34.8 1 27 1C19.8 1 13.7 5.8 11.7 12.4C6.2 13 2 17.6 2 23.2C2 27 6.5 30 12 30Z" fill="#F3E8FF"/>
                </svg>

                <span class="nb-not-found__number">404</span>

                <svg class="nb-not-found__deco nb-not-found__deco--right" width="44" height="44" viewBox="0 0 44 44" fill="none">
                    <circle cx="22" cy="22" r="16" fill="#FFD166"/>
                    <circle cx="22" cy="22" r="20" stroke="#FFF3CC" stroke-width="4"/>
                    <path d="M36 6L37.5 9.5L41 11L37.5 12.5L36 16L34.5 12.5L31 11L34.5 9.5L36 6Z" fill="#FF4D8F"/>
                </svg>
            </div>

            <p class="nb-not-found__eyebrow">Looks like a wrong turn</p>
            <h1 id="nb-not-found-title">We couldn’t find that page</h1>
            <p class="nb-not-found__copy">
                The link may be broken or outdated, or the page may have moved. Let’s get you back to exploring NutriBuddy.
            </p>

            <div class="nb-not-found__actions">
                <a class="nb-not-found__button nb-not-found__button--primary" href="{{ route('home') }}">
                    Go to Home
                    <span aria-hidden="true">&rarr;</span>
                </a>
                <a class="nb-not-found__button nb-not-found__button--secondary" href="{{ route('product') }}">
                    Browse Products
                </a>
            </div>
            <p class="nb-not-found__help">
                Need help finding something? Visit our <a href="{{ route('contact') }}">Contact Us</a> page or use search in the top menu.
            </p>
        </div>
    </section>

@push('styles')
    <style>
        .nb-not-found,
        .nb-not-found * {
            box-sizing: border-box;
        }

        .nb-not-found {
            min-height: calc(100vh - 120px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: clamp(132px, 14vw, 156px) 20px clamp(56px, 8vw, 96px);
            background:
                radial-gradient(circle at 14% 20%, rgba(255, 213, 107, .24), transparent 28%),
                radial-gradient(circle at 86% 80%, rgba(151, 112, 219, .16), transparent 30%),
                #fffdf9;
            font-family: 'Nunito', sans-serif;
        }

        .nb-not-found__card {
            width: min(100%, 640px);
            margin: 0 auto;
            padding: clamp(28px, 5vw, 52px) clamp(22px, 5vw, 48px);
            border: 1.5px solid #ede4f7;
            border-radius: 28px;
            background: rgba(255, 255, 255, .96);
            box-shadow: 0 24px 64px rgba(61, 39, 91, .09);
            text-align: center;
        }

        .nb-not-found__badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 14px;
            margin-bottom: 18px;
            border-radius: 999px;
            background: #fdf2f8;
            border: 1px solid #fbcfe8;
            color: var(--pk, #ff4d8f);
            font-size: .75rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        .nb-not-found__art {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: clamp(12px, 3vw, 24px);
            margin: 0 auto 18px;
        }

        .nb-not-found__deco {
            flex-shrink: 0;
        }

        .nb-not-found__number {
            display: inline-block;
            color: #593091;
            font-family: 'Fredoka', 'Nunito', sans-serif;
            font-size: clamp(64px, 14vw, 108px);
            font-weight: 700;
            letter-spacing: .02em;
            line-height: 1;
            text-shadow: 0 6px 0 #f1e6ff;
        }

        .nb-not-found__eyebrow {
            margin: 0 0 8px;
            color: #7951a6;
            font-size: .78rem;
            font-weight: 900;
            letter-spacing: .12em;
            text-transform: uppercase;
        }

        .nb-not-found h1 {
            margin: 0;
            color: #2c2140;
            font-family: 'Fredoka', 'Nunito', sans-serif;
            font-size: clamp(1.75rem, 4.5vw, 2.55rem);
            font-weight: 600;
            line-height: 1.15;
        }

        .nb-not-found__copy {
            max-width: 460px;
            margin: 14px auto 0;
            color: #645c70;
            font-family: 'DM Sans', sans-serif;
            font-size: 1rem;
            line-height: 1.65;
        }

        .nb-not-found__actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
            margin-top: 28px;
        }

        .nb-not-found__button {
            display: inline-flex;
            min-height: 48px;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 24px;
            border: 1.5px solid transparent;
            border-radius: 999px;
            font-family: 'Nunito', sans-serif;
            font-size: .95rem;
            font-weight: 800;
            line-height: 1.2;
            text-decoration: none;
            transition: transform .18s ease, box-shadow .18s ease, background-color .18s ease, border-color .18s ease;
        }

        .nb-not-found__button:hover {
            transform: translateY(-2px);
        }

        .nb-not-found__button:focus-visible {
            outline: 3px solid #e5bdff;
            outline-offset: 3px;
        }

        .nb-not-found__button--primary {
            color: #fff;
            background: #65389b;
            box-shadow: 0 10px 22px rgba(101, 56, 155, .22);
        }

        .nb-not-found__button--primary:hover {
            color: #fff;
            background: #512a83;
        }

        .nb-not-found__button--secondary {
            color: #563583;
            border-color: #dfd0f0;
            background: #fff;
        }

        .nb-not-found__button--secondary:hover {
            color: #563583;
            background: #faf6ff;
            border-color: #cbb2e8;
        }

        .nb-not-found__help {
            margin: 22px 0 0;
            color: #7e7688;
            font-family: 'DM Sans', sans-serif;
            font-size: .85rem;
            line-height: 1.5;
        }

        .nb-not-found__help a {
            color: #65389b;
            font-weight: 700;
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .nb-not-found {
                min-height: auto;
                padding: 108px 14px 48px;
            }

            .nb-not-found__card {
                border-radius: 22px;
            }

            .nb-not-found__deco {
                width: 36px;
                height: auto;
            }
        }

        @media (max-width: 480px) {
            .nb-not-found__actions {
                flex-direction: column;
            }

            .nb-not-found__button {
                width: 100%;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .nb-not-found__button {
                transition: none;
            }
        }
    </style>
@endpush
@endsection
