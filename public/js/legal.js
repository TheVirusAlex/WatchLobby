(() => {
    const layout = document.querySelector('.legal-layout');

    if(!layout) return;

    const toc = layout.querySelector('.legal-toc');
    const printButton = layout.querySelector('[data-legal-print]');
    const compact = window.matchMedia('(max-width: 900px)');

    function updateContents(){
        toc.open = !compact.matches;
    }

    updateContents();

    if(compact.addEventListener){
        compact.addEventListener('change', updateContents);
    }else if(compact.addListener){
        compact.addListener(updateContents);
    }

    printButton.hidden = false;
    printButton.addEventListener('click', () => window.print());
})();
