(function(){
    var tabs = document.querySelectorAll('.tap-agency-tab');
    tabs.forEach(function(t){
        t.addEventListener('click', function(e){
            tabs.forEach(function(x){ x.classList.remove('is-active'); });
            t.classList.add('is-active');
        });
    });
    // Highlight active tab on scroll
    var sections = ['servicios','resenas','contacto'].map(function(id){ return document.getElementById(id); }).filter(Boolean);
    if (sections.length && 'IntersectionObserver' in window) {
        var obs = new IntersectionObserver(function(entries){
            entries.forEach(function(en){
                if (en.isIntersecting) {
                    tabs.forEach(function(t){ t.classList.remove('is-active'); });
                    var a = document.querySelector('.tap-agency-tab[href="#'+en.target.id+'"]');
                    if (a) a.classList.add('is-active');
                }
            });
        }, {rootMargin:'-40% 0px -50% 0px'});
        sections.forEach(function(s){ obs.observe(s); });
    }
})();
