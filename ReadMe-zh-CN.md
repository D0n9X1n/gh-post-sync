GH Post Sync
---

[English](./ReadMe.md)

在 GitHub 上用 Markdown 写博客，一键导入 WordPress。

GH Post Sync 从 GitHub 获取 Markdown 文件，使用 GitHub 的 Markdown 渲染器生成内容，并填入文章编辑器。相对路径图片（例如 `./images/photo.jpg`）会改为直接的 `raw.githubusercontent.com` 地址。图片文件由 GitHub 提供；WordPress 不下载图片，也不创建媒体库附件。

> 本插件在 1.0.0 之前名为 **WP Github Fetcher**。

![区块编辑器中的 GitHub Sync 面板](./images/gh-post-sync.png)

## Features

- 支持公开 Markdown，以及通过令牌获取的私有 Markdown。图片必须公开可访问。
- 使用 GitHub 渲染器，将表格、列表、代码和标题转换为 WordPress 内容。最终外观由网站主题决定。
- 直接使用 GitHub 托管的图片，重复同步不会产生本地副本。
- 支持区块编辑器和经典编辑器。
- 只有能编辑当前文章的登录用户可以同步。
- 同步只填入编辑器。点击保存或发布之前，不会保存文章内容。

## Requirements

- WordPress 6.6 或更高版本。
- PHP 7.4 或更高版本，并启用 DOM 扩展。

## Install

1. 从[最新发行版](https://github.com/D0n9X1n/gh-post-sync/releases/latest)下载 `gh-post-sync.zip`。
2. 在 WordPress 中打开 **插件 > 安装插件 > 上传插件**，上传 ZIP 并启用 **GH Post Sync**。
3. 如果安装过 **WP Github Fetcher**，请停用并删除旧插件。旧接口没有访问控制。

## Set up

打开 **设置 > GH Post Sync**。页面先展示三步使用指南和 **Site check** 状态表，每项显示 **Ready**（就绪）或 **Needs help**（需要帮助）。这些检查针对网站正在使用的 PHP，不是服务器软件包清单，也不是实时网络测试。

- **Allowed repositories**：每行一个 `owner/repo`，例如 `owner/blog`。插件拒绝导入列表之外的仓库。默认列表为空，必须添加至少一个仓库。
- **GitHub token**：私有仓库需要令牌。认证请求的 GitHub 限额通常从每小时 60 次提高到 5,000 次。创建一个仅对允许仓库具有 **Contents 只读权限**的[细粒度令牌](https://github.com/settings/personal-access-tokens/new)。该字段只写不读，保存后页面仅显示末尾 4 个字符。

也可以在 `wp-config.php` 中定义以下常量。常量优先于设置页，即使其值为空字符串。空令牌会禁用数据库中保存的令牌；空仓库列表会禁止所有同步：

```php
define( 'GH_POST_SYNC_TOKEN', 'github_pat_...' );
define( 'GH_POST_SYNC_REPOS', 'owner/blog' ); // 多个仓库用逗号或换行分隔。
```

## Use

1. 打开一篇文章。
2. 粘贴 GitHub 文件地址，例如 `https://github.com/owner/repo/blob/master/docs/post.md`：
   - **区块编辑器**：文章侧栏中的 **GitHub Sync** 面板。
   - **经典编辑器**：**发布**框中的输入栏。
3. 点击 **Sync from GitHub**。如果文章已有内容，需要确认替换。
4. 检查导入结果，然后保存或发布。

插件会记住文章的源地址，后续同步只需一次点击。带斜杠的分支名支持最多 10 次额外的路径与分支组合尝试。使用提交 SHA 的文件地址可以避免分支路径歧义。

这是手动、单向导入。不会自动发布、监听 GitHub 推送或解析 YAML front matter。具有同步权限的作者可以通过配置的令牌读取所有允许的仓库，因此只应加入你打算向这些作者开放的仓库。服务器端令牌可以读取私有 Markdown，但不会让私有图片对读者公开。插件不会向文章插入令牌或临时签名地址。使用 GitHub 图片托管时，请确保图片仓库公开可访问。

### How the title is chosen

- 首行标题作为文章标题，并从正文删除。支持 `# Title` 以及下一行使用 `===` 或 `---` 的 Setext 标题。
- 没有首行标题时，使用不含 `.md` 的文件名。

### Images

- 相对路径以 Markdown 文件所在目录为基准。以 `/` 开头的路径以仓库根目录为基准。
- 越出仓库根目录的路径和空图片路径会被移除，并显示警告。
- 插件不会下载或检查图片。不存在或私有的图片仍然无法向读者显示。
- 原始图片地址保留源地址中的分支、标签或提交。分支图片可以随 GitHub 更新而变化；使用提交 SHA 可以固定版本。
- 绝对图片地址（例如 `https://...`）保持不变。

对于 `https://github.com/owner/blog/blob/master/docs/post.md`，`./images/photo.jpg` 会变为：

```text
https://raw.githubusercontent.com/owner/blog/master/docs/images/photo.jpg
```

## When something goes wrong

同步失败时，两种编辑器都会打开 **Could not sync** 错误窗口。请求失败不会改动当前文章。窗口说明原因和下一步。展开 **Technical details** 或点击 **Copy details**，可以把错误代码和 HTTP 状态交给网站管理员。原始服务器页面、堆栈信息和令牌不会包含在复制内容中。

如果 **HTML reader** 显示 **Needs help**，点击设置页的 **Install dependency**。按钮只展示命令，不会执行。命令是供服务器管理员参考的 Debian/Ubuntu 示例，匹配网站的 PHP 版本。PHP-FPM 和 Apache 使用不同的重载命令；无法判断 PHP 服务时，页面会提示咨询主机服务商。

例如 Ubuntu 使用 PHP 8.3 和 PHP-FPM 时：

```sh
sudo apt-get update &&
sudo apt-get install --no-remove php8.3-xml &&
sudo systemctl reload php8.3-fpm
```

请在 VM 上运行命令，不要在 WordPress 中运行。终端使用的 PHP 版本可能与网站不同。不确定时，或服务器策略禁用了 DOM 时，请咨询主机服务商。修改服务器后重新加载设置页。剪贴板不可用时，**Copy commands** 和 **Copy details** 会提供可手动选择复制的文本。

## Develop

不需要 JavaScript 构建。测试使用 [WordPress Playground](https://github.com/WordPress/wordpress-playground)，需要 Node.js，但不需要本机 PHP：

```sh
tests/run.sh                 # 全部测试
tests/run.sh sync            # 仅同步测试
tests/run.sh settings        # 仅设置测试
tests/run.sh dependencies    # 在真实 WordPress 中禁用 DOMDocument 后测试
WP_VERSION=6.6 PHP_VERSION=7.4 tests/run.sh  # 最低支持版本
node --test tests/*.test.mjs # 版本校验和错误窗口测试
```

构建发行 ZIP：

```sh
./publish.sh   # 输出 ../gh-post-sync.zip
```

## Release

CI 会启动真正的 WordPress、激活插件，并执行 REST 与设置集成测试。矩阵为 WordPress **6.6 和最新版本**，分别配合 PHP **7.4 和 8.3**。GitHub 响应使用测试数据，但 WordPress 本身不是模拟对象。四种组合全部通过后才允许发布。

发布新的稳定版本：

1. 在经过评审的 PR 中，同时修改 `gh-post-sync.php` 的 `Version:` 和 `GHPS_VERSION`。
2. 所有检查通过后合并，并检出已验证的合并提交。
3. 推送匹配的稳定版本标签，例如：

```sh
git tag -a v1.0.1 -m "GH Post Sync 1.0.1"
git push origin v1.0.1
```

推送 `v*` 标签会自动触发 **Release** 工作流。标签必须符合 `vMAJOR.MINOR.PATCH`，并与插件的两个版本值一致。工作流调用同一套四组合 WordPress CI，只发布本次运行中通过测试的构建产物。

发行版包含 `gh-post-sync.zip` 和 `SHA256SUMS`。将两者下载到同一目录，执行 `sha256sum -c SHA256SUMS` 验证；macOS 可以使用 `shasum -a 256 -c SHA256SUMS`。向 WordPress 上传插件 ZIP，而不是 GitHub 自动生成的源码压缩包。

分支或 PR 推送不会发布发行版。测试任务仅有仓库只读权限，只有发布任务具有 `contents: write`。重新运行标签工作流时，若已有同标签发行版或草稿，会失败退出而不是覆盖。如果发布中途失败，请先检查草稿再重试；工作流不会自动删除或替换已有发行版。

## License

MIT。参见 [LICENSE](./LICENSE)。
