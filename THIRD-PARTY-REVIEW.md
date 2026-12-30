# Third-party software, assets, and release notices

This file scopes the first-party MIT license to the NeutrinoWeb CMS code and NeutrinoWeb-created assets. It does not relicense third-party work or authorize use of third-party trade marks.

| Component | Origin / version | License and evidence |
|---|---|---|
| VvvebJs | [givanz/VvvebJs](https://github.com/givanz/VvvebJs), commit `1acbab7ebfe3e7b004f1f18c039d26550fc04bd8`; user-supplied source archive SHA256 `c0ab21c8a116fbbdead5cb15a3824ee75d90acc7890f27ac38703f37d279d7e8` | [Original Apache-2.0 LICENSE](public_html/assets/vvveb/LICENSE), [Credits](public_html/assets/vvveb/Credits.md), [Provenance and modification summary](public_html/assets/vvveb/PROVENANCE.txt). Existing copyright and notices retained, including in modified JS and CSS. |
| Bootstrap | [Official npm bootstrap 5.3.3](https://registry.npmjs.org/bootstrap/5.3.3) | [Exact packaged MIT license](public_html/assets/vvveb/licenses/Bootstrap-5.3.3-LICENSE.txt). Vendored bootstrap.min.js byte-for-byte matches published package; CSS bundle retains Bootstrap 5.3.3 header. |
| Popper | [Official npm @popperjs/core 2.9.2](https://registry.npmjs.org/@popperjs%2Fcore/2.9.2) | [Exact packaged MIT license](public_html/assets/vvveb/licenses/Popper-2.9.2-LICENSE.txt). Vendored JS byte-for-byte matches official package. |
| Line Awesome | [Official npm 1.3.0](https://registry.npmjs.org/line-awesome/1.3.0), [Icons8 project](https://github.com/icons8/line-awesome) | All 15 bundled font asset files byte-for-byte match official package; official metadata MIT and [original dual-license declaration](public_html/assets/vvveb/licenses/Line-Awesome-1.3.0-ORIGINAL-LICENSE.md) offering MIT retained; [MIT option text and Icons8 attribution](public_html/assets/vvveb/licenses/Line-Awesome-1.3.0-MIT.txt). |
| Ionicons fonts | [Ionicons](https://ionic.io/ionicons), vendored upstream files | [Original MIT license preserved](public_html/assets/vvveb/licenses/Ionicons-LICENSE.txt). Exact upstream package version not independently established; original VvvebJs attribution retained. |
| Vazirmatn | [rastikerdar/Vazirmatn](https://github.com/rastikerdar/vazirmatn) | [Original SIL Open Font License 1.1 and copyright preserved](public_html/assets/Vazirmatn-OFL.txt). |
| Visual builder icons | 17 new simple geometric NeutrinoWeb SVGs replace the original selected `libs/builder/icons/*.svg` files at unchanged paths | First-party MIT. Original upstream assets had broad Credits but some exact asset-specific provenance could not be established; these assets are **not** redistributed in this release. No external icon source used for replacements. |
| NeutrinoWeb branding and product sample assets | First-party project assets | Refer to project owner for brand rights. The sample images are illustrative, not customer data. |

Official package downloads were verified against the package registry's SHA512 integrity before byte comparison. The npm packages themselves are **not** shipped. Original notices are preserved, including the original VvvebJs THIRD-PARTY-NOTICES with its historic release-candidate caveat. This review supplements rather than overwrites that record.

## Published-package integrity sources

- Bootstrap 5.3.3: `sha512-8HLCdWgyoMguSO9o+aH+iuZ+aht+mzW0u3HIMzVu7Srrpv7EBBxTnrFlSCskwdY1+EOFQSm7uMJhNQHkdPcmjg==`
- @popperjs/core 2.9.2: `sha512-VZMYa7+fXHdwIq1TDhSXoVmSPEGM/aa+6Aiq3nVVJ9bXr24zScr+NlKFKC3iPljA7ho/GAZr+d2jOf5GIRC30Q==`
- Line Awesome 1.3.0: `sha512-Y0YHksL37ixDsHz+ihCwOtF5jwJgCDxQ3q+zOVgaSW8VugHGTsZZXMacPYZB1/JULBi6BAuTCTek+4ZY/UIwcw==`

## Scope and limitations

This technical release audit verifies specific package versions, included notices, exact assets where possible, and original replacement icons. It is not a legal opinion or a blanket assertion that every trademark or all historical bundled CSS artwork may be used for every purpose. Do not remove upstream notices, copyright headers or attribution. The original VvvebJs logo remains an unreferenced vendor asset, not the default editor branding; no trademark permission is claimed.
