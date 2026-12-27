import DefaultTheme from 'vitepress/theme';
import { Tab, Tabs } from 'vue3-tabs-component';
import '@red-asuka/vitepress-plugin-tabs/dist/style.css';
import './style.css';
import CustomLayout from './Layout.vue';

export default {
  extends: DefaultTheme,
  Layout: CustomLayout,
  // enhanceApp({ app }: { app: any }) {
  //   app.component('Tab', Tab);
  //   app.component('Tabs', Tabs);
  // },
};
