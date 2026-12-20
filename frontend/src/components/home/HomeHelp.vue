<script setup lang="ts">
import HomeBlock from './HomeBlock.vue'

const FILES = [
    'views/HomePage.vue — страница: порядок блоков, перетаскивание, закрытые блоки-кирпичи',
    'components/home/HomeBlockSlot.vue, homeBlockControl.ts — место блока на странице и кнопка ✕',
    'components/home/HomeBlock.vue — общая рамка блока: заголовок, сводка, сворачивание',
    'components/home/HomeHelp.vue — эта справка',
    'components/home/HomeBoards.vue, HomeBoardTile.vue — мои доски',
    'components/home/HomeToday.vue — Today',
    'components/home/HomeMyCards.vue, HomeCardRow.vue, useMyCards.ts — мои карточки',
    'components/home/HomeUnread.vue — непрочитанные уведомления',
    'components/home/HomeNews.vue — новости',
]
</script>

<template>
    <HomeBlock title="Справка по компоненту">
        <div class="space-y-3 p-4 text-sm text-body">
            <ul class="list-disc space-y-1 pl-5">
                <li>Все блоки двигаются — тащите за заголовок.</li>
                <li>На мобиле изначально свёрнуты, тап по заголовку разворачивает.</li>
                <li>✕ закрывает блок: внизу остаётся кирпич с названием, тык по нему — блок снова на своём месте.</li>
                <li>Состояние не сохраняется: после перезагрузки порядок и свёрнутость сбрасываются.</li>
            </ul>
            <p>Вся новая главная страница лежит в <code>frontend/src/</code>, в компонентах:</p>
            <ul class="space-y-0.5 font-mono text-xs text-muted">
                <li v-for="file in FILES" :key="file">{{ file }}</li>
            </ul>
        </div>
    </HomeBlock>
</template>
