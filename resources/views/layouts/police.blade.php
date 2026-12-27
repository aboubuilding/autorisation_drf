{{-- Polices de l'interface (servies par Google Fonts ; polices système si hors connexion) :
     Kumbh Sans pour le texte, Playfair Display pour les titres. --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Kumbh+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700;800&display=swap">
<style>
    :root {
        --drf-font: 'Kumbh Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
        --drf-font-titre: 'Playfair Display', Georgia, 'Times New Roman', serif;
        --bs-body-font-family: var(--drf-font);
    }
    body, button, input, select, textarea, table, .swal2-popup { font-family: var(--drf-font) !important; }
    h1, h2, h3, h4, h5, h6, .h1, .h2, .h3, .h4, .h5, .h6, .modal-title, .swal2-title { font-family: var(--drf-font-titre) !important; letter-spacing: 0; }
    .dropdown-header { font-family: var(--drf-font) !important; }
</style>
