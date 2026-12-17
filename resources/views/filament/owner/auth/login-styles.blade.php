{{-- Diseño del login del portal de propietarios basado en Plantillas/login-rio-grande-fotografia.html.
    Se inyecta solo en páginas de autenticación del panel owner (guard en OwnerPanelProvider);
    el panel admin mantiene el login por defecto de Filament. --}}
@php
    $backgroundUrl = asset('images/login-petirrojo.webp');
    $communityName = \App\Models\CommunitySetting::displayName();
@endphp

<style>
    /* Plantilla Río Grande: fondo fotográfico fijo con degradado de sombra. */
    :root{color-scheme:light}
    body{background:#1b3325}
    .lf-login-bg{position:fixed;inset:0;z-index:-2;background:#14291c;overflow:hidden}
    .lf-login-bg::before{content:"";position:absolute;inset:0 31% 0 0;background:url("{{ $backgroundUrl }}") center 58%/cover no-repeat;mask-image:linear-gradient(to right,#000 79%,transparent 100%)}
    .lf-login-shade{position:fixed;inset:0;z-index:-1;background:linear-gradient(0deg,rgba(8,24,16,.47),transparent 34%),linear-gradient(90deg,transparent 58%,rgba(12,29,18,.40) 80%,rgba(12,29,18,.25))}

    /* Shell de dos columnas: texto de contexto a la izquierda, tarjeta a la derecha. */
    .fi-simple-layout{min-height:100vh;min-height:100dvh;display:grid !important;grid-template-columns:1fr minmax(365px,450px);align-items:center;gap:40px;padding:48px clamp(36px,7vw,120px);background:transparent !important}
    .lf-login-context{grid-column:1;color:#fff;align-self:end;padding-bottom:29px;text-shadow:0 2px 20px #0e201a99}
    .lf-login-context p{font-size:14px;letter-spacing:.04em;margin:0 0 7px;font-weight:600}
    .lf-login-context h2{font-size:clamp(25px,3vw,42px);line-height:1.13;margin:0;font-weight:600;max-width:520px;letter-spacing:-.04em}
    .fi-simple-main-ctn{grid-column:2;width:100%;max-width:none;padding:0;background:transparent}
    main.fi-simple-main{max-width:none;width:100%;padding:0;background:transparent;box-shadow:none}

    /* Tarjeta de acceso. */
    .fi-simple-page{background:#fff !important;box-shadow:0 24px 75px rgba(2,22,10,.26);border:1px solid rgba(255,255,255,.55);border-radius:20px;padding:38px 38px 30px;width:100%}
    .fi-simple-page-content{padding:0}
    .fi-simple-header{display:block;margin:0;text-align:left}
    .fi-simple-header-heading{font-size:27px;font-weight:700;letter-spacing:-.04em;line-height:1.2;margin:0 0 7px;color:var(--lf-text,#172B24)}
    .fi-simple-header-subheading{font-size:14px;color:var(--lf-text-muted,#5d6b63);margin:0 0 27px;line-height:1.55}

    /* Campos. */
    .fi-sc-form .fi-fo-field{margin-bottom:20px}
    .fi-fo-field-label{font-weight:600;font-size:13px;color:var(--lf-text,#172B24);display:block;margin-bottom:8px}
    .fi-fo-field-label-content{color:inherit}
    .fi-input-wrp{min-height:47px;border:1px solid var(--lf-border,#dce5df);border-radius:9px;background:#fff;transition:border-color .15s,box-shadow .15s}
    .fi-input-wrp:focus-within{border-color:var(--lf-green,#1e6432);box-shadow:0 0 0 3px rgba(30,100,50,.09)}
    .fi-input{width:100%;min-width:0;padding:13px 14px;border:0;outline:0;background:transparent;font:inherit;font-size:14px;color:var(--lf-text,#172B24)}
    .fi-input::placeholder{color:#919993}
    .fi-input-wrp-suffix .fi-icon-btn{color:#6b756d}
    .fi-input-wrp-suffix .fi-icon-btn:hover{color:var(--lf-green,#1e6432)}
    input.fi-checkbox-input{width:16px;height:16px;accent-color:var(--lf-green,#1e6432);margin:0}
    .fi-fo-field-wrp-error-list,.fi-fo-field-wrp-error-message{color:var(--lf-danger,#b42318);font-size:12.5px;line-height:1.5;margin:8px 0 0}

    /* Botón de acceso. */
    .fi-sc-form .fi-btn{width:100%;min-height:48px;border-radius:9px;font-size:14px;font-weight:600}
    .fi-sc-form .fi-btn:hover{transform:none}

    /* Enlaces y acceso administrador. */
    .fi-simple-page a{color:var(--lf-green,#1e6432)}
    .lf-login-switch{margin-top:24px;padding-top:20px;border-top:1px solid #e8ede7;font-size:13px;color:var(--lf-text-muted,#5d6b63);text-align:center;line-height:1.6}
    .lf-login-switch a{font-weight:600}

    button:focus-visible,a:focus-visible{outline:2px solid #8da78f;outline-offset:3px}

    /* Tablet y móvil: tarjeta flotante sobre la fotografía a pantalla completa. */
    @media(max-width:850px){
        body{background:#14291c}
        .fi-simple-layout{display:block !important;min-height:100vh;min-height:100svh;margin:0 auto;padding:clamp(170px,30vh,300px) max(22px,env(safe-area-inset-right)) max(24px,env(safe-area-inset-bottom)) max(22px,env(safe-area-inset-left));padding-top:clamp(170px,30svh,300px)}
        .lf-login-context{display:none}
        .lf-login-bg::before{inset:0;mask-image:none;background-position:center 62%;background-size:cover}
        .lf-login-shade{background:linear-gradient(0deg,rgba(8,24,16,.22),rgba(8,24,16,.05) 70%)}
        .fi-simple-page{max-width:540px;margin:0 auto;border:1px solid rgba(255,255,255,.7);border-radius:20px;box-shadow:0 12px 40px rgba(6,23,11,.34);padding:26px 24px 23px}
        .fi-fo-field{margin-bottom:15px}
        .fi-input-wrp{min-height:49px}
        .fi-input{font-size:16px;padding:12px 13px}
        .fi-sc-form .fi-btn{min-height:50px;font-size:16px}
        .lf-login-switch{margin-top:19px;padding-top:15px}
    }
    @media(max-width:600px) and (orientation:portrait){
        .lf-login-bg::before{background-size:auto 170%;background-position:56% 100%}
    }
    @media(max-width:380px){
        .fi-simple-page{padding-left:18px;padding-right:18px}
    }
    @media(max-height:500px) and (max-width:850px) and (orientation:landscape){
        .fi-simple-layout{padding-top:130px}
    }
    @media(prefers-reduced-motion:reduce){
        .fi-input-wrp{transition:none !important}
    }
</style>

<div class="lf-login-bg" aria-hidden="true"></div>
<div class="lf-login-shade" aria-hidden="true"></div>
<div class="lf-login-context">
    <p>{{ $communityName }}</p>
    <h2>Portal de propietarios</h2>
</div>
