# Source after Oh My Zsh loads agnoster. The selection file is data, not shell code.
if [[ -o interactive && ${ZSH_THEME:-} == agnoster && $PROMPT == *'$(build_prompt)'* ]] &&
   (( $+functions[build_prompt] && $+functions[prompt_dir] )); then
  # Keep the startup selection separate from the environment Herdr inherits at command time.
  typeset -g _fight_theme_agnoster_selection="${XDG_CONFIG_HOME:-$HOME/.config}/fight-theme/agnoster"
  function fight-theme {
    FIGHT_THEME_AGNOSTER_SELECTION="$_fight_theme_agnoster_selection" \
      ZDOTDIR="${ZDOTDIR-$HOME}" FIGHT_THEME_AGNOSTER_HOOK="${${(%):-%x}:A}" command fight-theme "$@"
  }

  () {
    local palette
    [[ $_fight_theme_agnoster_selection == /* && -r $_fight_theme_agnoster_selection ]] || return 0
    IFS= read -r palette < "$_fight_theme_agnoster_selection" || return 0
    case $palette in
      catppuccin|catppuccin-latte|tokyo-night|tokyo-night-day|dracula|nord|\
      gruvbox-dark|gruvbox-light|one-dark|one-light|solarized|solarized-light|\
      kanagawa|kanagawa-lotus|rose-pine|rose-pine-dawn|vesper)
        source "${${(%):-%x}:A:h}/fight-${palette}.zsh" ;;
    # Inheritance mode, custom paths and unknown names are not Fight palettes.
    esac
  }
fi
