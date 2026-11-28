<template>
  <div
    data-turbolinks="false"
    class="markdown-editor"
    :class="{ 'is-preview': isPreview }"
  >
    <md-editor
      class="markdown-editor"
      v-model="content"
      language="ja-JP"
      preview-theme="markdowneditor"
      :preview="false"
      :toolbars="toolbars"
      :footers="footers"
      :theme="colorScheme"
      :readOnly="isReadOnly"
      no-iconfont
      ref="editorRef"
    >
      <template #defToolbars>
        <NormalToolbar
          title="プレビュー"
          @onClick="togglePreview"
          :class="{ 'md-preview': isPreview }"
        >
          <template #trigger>
            <svg class="md-editor-icon" aria-hidden="true">
              <use xlink:href="#md-editor-icon-preview"></use>
            </svg>
            プレビュー
          </template>
        </NormalToolbar>
      </template>
      <template #defFooters>
        <span>
          <a href="/staff/markdown-guide" target="_blank">Markdownガイド</a>
        </span>
      </template>
    </md-editor>
    <input
      type="hidden"
      :name="inputName"
      v-if="inputName"
      :value="content"
      :disabled="isReadOnly"
    />
    <MarkdownEditorIcons v-if="shouldRenderIconSvg" />
  </div>
</template>

<script>
import { MdEditor, NormalToolbar, config } from "md-editor-v3";
import "md-editor-v3/lib/style.css";
import JA_JP from "@vavt/md-editor-extension/dist/locale/jp-JP";
import MarkdownEditorIcons from "./MarkdownEditorIcons.vue";

config({
  editorConfig: {
    languageUserDefined: {
      "ja-JP": {
        ...JA_JP,
        toolbarTips: {
          ...JA_JP.toolbarTips,
          title: "見出し",
          revoke: "取り消す",
          next: "やり直す",
        },
        linkModalTips: {
          ...JA_JP.linkModalTips,
          linkTitle: "リンクを追加",
          imageTitle: "画像を追加",
          descLabel: "表示文字列:",
          descLabelPlaceHolder: "",
          urlLabel: "リンク先:",
          urlLabelPlaceHolder: "",
          buttonOK: "OK",
        },
        footer: {
          ...JA_JP.footer,
          markdownTotal: "文字数",
        },
      },
    },
  },
});

const isDarkQuery = window.matchMedia("(prefers-color-scheme: dark)");

export default {
  components: {
    MdEditor,
    NormalToolbar,
    MarkdownEditorIcons,
  },
  props: {
    inputName: {
      type: String,
      default: null,
    },
    defaultValue: {
      type: String,
      default: "",
    },
    disabled: {
      type: Boolean,
      default: false,
    },
    readOnly: {
      type: Boolean,
      default: false,
    },
  },
  data() {
    return {
      content: "",
      colorScheme: "light",
      shouldRenderIconSvg: false,
      isPreview: false,
    };
  },
  computed: {
    toolbars() {
      return [
        "bold",
        "italic",
        "strikeThrough",
        "title",
        "-",
        "quote",
        "unorderedList",
        "orderedList",
        "-",
        "link",
        "table",
        "-",
        "revoke",
        "next",
        "-",
        0,
      ];
    },
    footers() {
      return ["markdownTotal", "=", 0];
    },
    isReadOnly() {
      return this.disabled || this.readOnly;
    },
  },
  mounted() {
    this.content = this.defaultValue;
    this.handleChangeColorScheme();
    isDarkQuery.addEventListener("change", this.handleChangeColorScheme);

    this.$nextTick(() => {
      // ツールバー用のアイコンが正常に表示されないことがある問題を解消
      if (!document.querySelector('[id^="md-editor-icon-"]')) {
        this.shouldRenderIconSvg = true;
      }
    });
  },
  unmounted() {
    isDarkQuery.removeEventListener("change", this.handleChangeColorScheme);
  },
  methods: {
    handleChangeColorScheme() {
      const metaColorScheme = document.querySelector("meta[name=color-scheme]")
        .content;

      if (metaColorScheme === "light" || metaColorScheme === "dark") {
        this.colorScheme = metaColorScheme;
      } else if (isDarkQuery.matches) {
        this.colorScheme = "dark";
      } else {
        this.colorScheme = "light";
      }
    },
    togglePreview() {
      // 未入力（null）のままプレビューすると md-editor がエラーになるため空文字にする
      if (this.content === null) {
        this.content = "";
      }
      this.isPreview = !this.isPreview;
      this.$refs.editorRef.togglePreview();
    },
  },
};
</script>

<style lang="scss">
@use "@/sass/v2/modules/_markdown";

.markdown-editor {
  width: 100%;
  height: 50em;
  max-height: 80svi;
}

.markdowneditor-theme {
  @extend .markdown;
}

.md-editor-toolbar-wrapper .md-editor-toolbar-item {
  display: inline-flex;
  align-items: center;
  font-size: 13px;
  flex-shrink: 0;
}
.md-preview {
  color: $color-focus-primary;
  font-weight: bold;
}

// スマホでは、ツールバーを折り返し、プレビュー中は入力欄を隠してプレビューだけを表示する。
// md-editor-v3 v7 には v4 の has-preview クラスがないため、isPreview の状態で判定する。
// 入力欄側の幅は md-editor が inline style で指定するため !important で上書きする。
@media screen and (max-width: 720px) {
  .markdown-editor {
    .md-editor-toolbar > * {
      flex-wrap: wrap;
      row-gap: 8px;
    }

    &.is-preview .md-editor-content-wrapper {
      > .md-editor-custom-scrollbar:first-child {
        width: 0 !important;
      }

      .md-editor-resize-operate {
        display: none !important;
      }
    }
  }
}
</style>
