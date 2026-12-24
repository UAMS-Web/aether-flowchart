// Control Panel entry point. Components and fieldtypes register inside the booting callback,
// so they run once Statamic has initialized.
import FlowchartFieldtype from './components/fieldtypes/FlowchartFieldtype.vue';

Statamic.booting(() => {
    // The step list editor; Statamic looks a fieldtype's component up as `<handle>-fieldtype`
    Statamic.$components.register('aether_flowchart-fieldtype', FlowchartFieldtype);
});
