# Source after Oh My Zsh loads agnoster. The selection file is data, not shell code.
if [[ -o interactive && ${ZSH_THEME:-} == agnoster && $PROMPT == *'$(build_prompt)'* ]] &&
   (( $+functions[build_prompt] && $+functions[prompt_dir] )); then
  function fight-theme {
    # Pass the active hook and zsh's startup directory, even if ZDOTDIR is not exported.
    ZDOTDIR="${ZDOTDIR-$HOME}" FIGHT_THEME_AGNOSTER_HOOK="${${(%):-%x}:A}" command fight-theme "$@"
  }

  () {
    local selection=${XDG_CONFIG_HOME:-$HOME/.config}/fight-theme/agnoster palette
    [[ $selection == /* && -r $selection ]] || return 0
    IFS= read -r palette < "$selection" || return 0
    case $palette in
      gruvbox-dark|gruvbox-light) source "${${(%):-%x}:A:h}/fight-${palette}.zsh" ;;
    esac
  }
fi
