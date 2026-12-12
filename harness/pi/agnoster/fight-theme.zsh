# Source after Oh My Zsh loads agnoster. The selection file is data, not shell code.
if [[ ${ZSH_THEME:-} == agnoster ]]; then
  () {
    local selection=${XDG_CONFIG_HOME:-$HOME/.config}/fight-theme/agnoster palette
    [[ -r $selection ]] || return 0
    IFS= read -r palette < "$selection" || return 0
    case $palette in
      gruvbox-dark|gruvbox-light) source "${${(%):-%x}:A:h}/fight-${palette}.zsh" ;;
    esac
  }
fi
