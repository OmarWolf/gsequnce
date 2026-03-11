<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Secure Authentication · Loading</title>
    <!-- favicon: logo.svg as modern dynamic favicon -->
    <link rel="icon" type="image/svg+xml" href="public/assets/images/logo.svg">
    <link rel="mask-icon" href="public/assets/images/logo.svg" color="#6366F1">
    
    <!-- Apple touch icon / legacy fallback -->
    <link rel="apple-touch-icon" href="public/assets/images/logo.svg">
    
    <style>
        /* ===== MODERN RESET + DEEP PROFESSIONAL UI ===== */
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --primary: #6366f1;
            --primary-glow: rgba(99, 102, 241, 0.5);
            --surface: rgba(15, 23, 42, 0.65);
            --border-light: rgba(255, 255, 255, 0.08);
            --text-primary: rgba(255, 255, 255, 0.96);
            --text-secondary: rgba(255, 255, 255, 0.7);
            --text-muted: rgba(255, 255, 255, 0.45);
            --elegant-transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
        }

        body, html {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background: #030712; /* deep fallback */
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
            color: var(--text-primary);
        }

        /* ===== PREMIUM BACKGROUND: BLURED TRANSPARENT GLASS + BACK1.SVG ===== */
        .hero-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            z-index: 1;
            background-image: url('public/assets/images/back1.svg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            filter: blur(6px) brightness(0.85) saturate(1.2);
            transform: scale(1.05); /* subtle zoom to hide edge blur */
            transition: filter 0.3s ease;
        }

        /* sophisticated multilayer glass — blur + transparent gradient */
        .glass-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 2;
            background: radial-gradient(circle at 50% 40%, rgba(12, 20, 35, 0.45) 0%, rgba(6, 12, 25, 0.7) 100%);
            backdrop-filter: blur(12px) saturate(180%);
            -webkit-backdrop-filter: blur(12px) saturate(180%);
            transition: backdrop-filter 0.5s;
        }

        /* floating orbs — dynamic light to echo indigo tones */
        .orb {
            position: fixed;
            width: 45vh;
            height: 45vh;
            min-width: 400px;
            min-height: 400px;
            border-radius: 50%;
            background: var(--primary);
            filter: blur(110px);
            opacity: 0.18;
            z-index: 3;
            mix-blend-mode: soft-light;
            animation: orb-float 22s infinite alternate ease-in-out;
        }

        .orb.second {
            width: 60vh;
            height: 60vh;
            background: #818cf8;
            opacity: 0.1;
            bottom: -20vh;
            right: -10vw;
            filter: blur(130px);
            animation-delay: -5s;
            animation-duration: 28s;
        }

        @keyframes orb-float {
            0% { transform: translate(-15%, -10%) scale(1); }
            100% { transform: translate(15%, 15%) scale(1.2); }
        }

        /* ===== MAIN CARD – ULTRA-TRANSPARENT BLUR, BORDER GLOW ===== */
        .auth-loader {
            position: relative;
            z-index: 20;
            width: 420px;
            max-width: 90%;
            background: var(--surface);
            backdrop-filter: blur(16px) saturate(200%);
            -webkit-backdrop-filter: blur(16px) saturate(200%);
            border-radius: 36px;
            border: 1px solid var(--border-light);
            box-shadow: 0 25px 40px -15px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(255, 255, 255, 0.02) inset;
            padding: 2.5rem 2rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            transition: var(--elegant-transition);
            animation: card-appear 0.7s cubic-bezier(0.2, 0.9, 0.3, 1);
        }

        @keyframes card-appear {
            0% { opacity: 0; transform: translateY(20px) scale(0.96); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* ===== LOGO AREA – ELEVATED ABOVE LOADER ===== */
        .logo-frame {
            margin-bottom: 1.75rem;
            position: relative;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .logo {
            width: 70px;
            height: 70px;
            object-fit: contain;
            filter: drop-shadow(0 8px 18px rgba(99, 102, 241, 0.25));
            transition: transform 0.3s ease;
        }

        .logo:hover {
            transform: scale(1.02) rotate(0.5deg);
        }

        /* subtle ring around logo – sync with loader */
        .logo-ring {
            position: absolute;
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: transparent;
            border: 1.5px dashed rgba(255, 255, 255, 0.1);
            animation: slow-spin 30s linear infinite;
        }

        @keyframes slow-spin {
            to { transform: rotate(360deg); }
        }

        /* ===== REFINED LOADER – PULSE + SPIN ===== */
        .loader-spinner {
            position: relative;
            width: 72px;
            height: 72px;
            margin: 0.5rem 0 1.2rem;
        }

        .ring-enhanced {
            position: absolute;
            width: 100%;
            height: 100%;
            border-radius: 50%;
            border: 3px solid rgba(255, 255, 255, 0.06);
            border-top-color: var(--primary);
            border-right-color: rgba(99, 102, 241, 0.4);
            border-bottom-color: rgba(255, 255, 255, 0.02);
            border-left-color: rgba(255, 255, 255, 0.02);
            animation: spin 1.2s cubic-bezier(0.55, 0.15, 0.45, 0.85) infinite;
            box-shadow: 0 0 20px var(--primary-glow);
        }

        .ring-inner {
            position: absolute;
            top: 15%;
            left: 15%;
            width: 70%;
            height: 70%;
            border-radius: 50%;
            border: 2px solid rgba(255, 255, 255, 0.04);
            border-top-color: rgba(255, 255, 255, 0.4);
            animation: spin 1.8s reverse infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* ===== TYPOGRAPHY & PROGRESS ===== */
        .status-tag {
            font-size: 0.9rem;
            font-weight: 500;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: var(--text-secondary);
            margin-bottom: 0.9rem;
            background: rgba(255,255,255,0.02);
            padding: 0.2rem 0.8rem;
            border-radius: 40px;
            backdrop-filter: blur(4px);
            display: inline-block;
            border: 0.5px solid rgba(255,255,255,0.05);
        }

        .progress-container {
            width: 100%;
            margin-top: 0.8rem;
        }

        .progress-track {
            width: 100%;
            height: 6px;
            background: rgba(0, 0, 0, 0.25);
            border-radius: 12px;
            overflow: hidden;
            border: 0.5px solid rgba(255,255,255,0.05);
            box-shadow: inset 0 1px 4px rgba(0,0,0,0.3);
        }

        .progress-fill-luxury {
            width: 0%;
            height: 100%;
            background: linear-gradient(90deg, #6366f1, #8b5cf6, #818cf8);
            background-size: 200% 100%;
            border-radius: 12px;
            transition: width 0.5s ease-out;
            box-shadow: 0 0 10px #6366f1, 0 0 20px rgba(99,102,241,0.3);
            animation: gradient-shift 3s infinite alternate;
        }

        @keyframes gradient-shift {
            0% { background-position: 0% 50%; }
            100% { background-position: 100% 50%; }
        }

        /* subtle micro-info */
        .session-hint {
            margin-top: 1.6rem;
            font-size: 0.7rem;
            color: var(--text-muted);
            letter-spacing: 1px;
            display: flex;
            gap: 0.4rem;
            justify-content: center;
            align-items: center;
            border-top: 1px solid rgba(255,255,255,0.04);
            padding-top: 1.2rem;
            width: 100%;
        }

        .session-hint span {
            display: inline-block;
            width: 5px;
            height: 5px;
            background: var(--primary);
            border-radius: 50%;
            opacity: 0.6;
        }

        /* ===== FULLY RESPONSIVE & ACCESSIBLE ===== */
        @media (max-width: 480px) {
            .auth-loader {
                padding: 2rem 1.5rem;
                border-radius: 28px;
            }
            .hero-backdrop {
                filter: blur(5px) brightness(0.8);
            }
            .orb {
                opacity: 0.1;
            }
        }

        /* reduce motion – if user prefers */
        @media (prefers-reduced-motion: reduce) {
            .ring-enhanced, .ring-inner, .orb, .progress-fill-luxury, .logo-ring {
                animation: none;
            }
            .progress-fill-luxury {
                background: var(--primary);
            }
        }

        /* invisible but accessible fallback for meta refresh */
        .meta-fallback {
            display: none;
        }
    </style>
</head>
<body>

    <!-- 🖼️ Premium Background: back1.svg with artistic blur & zoom -->
    <div class="hero-backdrop" aria-hidden="true"></div>
    
    <!-- multi-layer glass to enhance readability -->
    <div class="glass-overlay" aria-hidden="true"></div>
    
    <!-- floating orbs → depth & movement behind glass -->
    <div class="orb" aria-hidden="true" style="top: -15vh; left: -10vw;"></div>
    <div class="orb second" aria-hidden="true"></div>

    <!-- 🔷 MAIN AUTH CARD – BLUR, LOGO, PROGRESS -->
    <main class="auth-loader">
        <!-- logo area above the loader: clean & professional -->
        <div class="logo-frame">
            <img src="public/assets/images/logo.svg" alt="Brand emblem" class="logo" width="70" height="70" loading="eager">
            <div class="logo-ring" aria-hidden="true"></div>
        </div>

        <!-- enhanced spinner with double ring / better UI -->
        <div class="loader-spinner" aria-label="loading, please wait">
            <div class="ring-enhanced"></div>
            <div class="ring-inner"></div>
        </div>

        <!-- dynamic status with elegant micro style -->
        <div class="status-tag" id="statusMessage">Initializing Session</div>
        
        <!-- smooth progress indicator -->
        <div class="progress-container">
            <div class="progress-track">
                <div class="progress-fill-luxury" id="progressFill" style="width: 0%;"></div>
            </div>
        </div>

        <!-- subtle detail – trust signal -->
        <div class="session-hint">
            <span></span> SECURE CONNECTION • TLS 1.3 <span></span>
        </div>
    </main>

    <!-- meta fallback for outdated / no-js environments - stays hidden but semantic -->
    <noscript>
        <meta http-equiv="refresh" content="2;url=public/login.php">
        <div style="position:fixed; bottom:20px; color:white; background:rgba(0,0,0,0.7); padding:1rem; border-radius:12px; z-index:100;">
            JavaScript disabled. <a href="public/login.php" style="color:#a5b4fc;">Continue to login →</a>
        </div>
    </noscript>

    <script>
        (function() {
            "use strict";

            // ----- PROFESSIONAL LOADER WITH SMOOTH SEQUENCE -----
            // references to DOM elements
            const statusEl = document.getElementById('statusMessage');
            const progressFill = document.getElementById('progressFill');

            // ---- enhanced progression timeline ----
            // each step: status text, progress percentage (as string width)
            const flowSteps = [
                { text: "🔐 Securing channel", width: "22%" },
                { text: "📡 Handshaking", width: "45%" },
                { text: "🛡️ Verifying environment", width: "68%" },
                { text: "⚡ Preparing dashboard", width: "87%" },
                { text: "✨ Ready — redirecting", width: "100%" }
            ];

            let stepIndex = 0;
            const TOTAL_DURATION = 2400; // smooth 2.4s total progression, feels instant yet premium
            const STEP_INTERVAL = Math.floor(TOTAL_DURATION / flowSteps.length);

            // clear any existing interval (safety)
            let intervalId = setInterval(() => {
                if (stepIndex < flowSteps.length) {
                    // update UI with current step
                    const current = flowSteps[stepIndex];
                    statusEl.textContent = current.text;
                    progressFill.style.width = current.width;
                    stepIndex++;
                } else {
                    // final step reached: redirect to login
                    clearInterval(intervalId);
                    // tiny delay for visual completion (100% fill visible)
                    setTimeout(() => {
                        // use replace for better history behavior
                        window.location.replace('public/login.php');
                    }, 180); // subtle 180ms to admire full progress
                }
            }, STEP_INTERVAL);

            // ---- graceful fallback: if steps take too long, redirect anyway ----
            // safety timer: 5 seconds max
            const safetyTimer = setTimeout(() => {
                clearInterval(intervalId);
                window.location.replace('public/login.php');
            }, 5500);

            // ---- edge case: when page is fully cached, ensure animation is visible ----
            window.addEventListener('load', function() {
                // make sure progress starts at 0 (reset if needed)
                progressFill.style.transition = 'width 0.4s cubic-bezier(0.23, 1, 0.32, 1)';
                statusEl.style.opacity = '1';
            });

            // ---- clear safety timer on successful redirect ----
            window.addEventListener('beforeunload', function() {
                clearTimeout(safetyTimer);
                clearInterval(intervalId);
            });

            // ---- small enhancement: dynamic greeting based on hours (luxury touch) ----
            const hour = new Date().getHours();
            let greeting = '';
            if (hour < 12) greeting = 'Good morning';
            else if (hour < 18) greeting = 'Good afternoon';
            else greeting = 'Good evening';
            
            // we can subtly insert greeting into first step (preserve security theme)
            if (flowSteps[0]) {
                flowSteps[0].text = `${greeting}, ${flowSteps[0].text}`;
                // update initial status immediately
                statusEl.textContent = flowSteps[0].text;
            }
        })();
    </script>

    <!-- tiny inline meta refresh for non-JS / search engines (fast fallback) -->
    <meta http-equiv="refresh" content="3; url=public/login.php" class="meta-fallback">
    <!-- content: 3 seconds – unobtrusive if JS works, reliable if not -->
</body>
</html>