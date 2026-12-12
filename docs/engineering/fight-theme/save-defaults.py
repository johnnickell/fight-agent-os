"""Render the fight-theme saved-default flow"""
from pathlib import Path

from diagrams import Diagram, Edge, Node

SOURCE = 'd5093d39a09c548db45b03a1d7f18ff2a2844bd4'

with Diagram(
    'fight-theme: save matching workspace defaults\nExisting implementation · ' + SOURCE,
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '15', 'pad': '0.25', 'ranksep': '0.50', 'labelloc': 't'},
    node_attr={'fontname': 'DejaVu Sans', 'fontsize': '11', 'shape': 'box', 'style': 'rounded',
               'fixedsize': 'false', 'height': '0.50', 'margin': '0.15', 'labelloc': 'c'},
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '9'},
):
    hook = Node('Interactive zsh · fight-theme.zsh\nPass active hook and selection path to launcher', nodeid='hook')
    preflight = Node('CLI · fight-theme\nValidate local paths and the imported iTerm2 preset\nConfirm the designated saved profile is the eligible default', nodeid='preflight')
    stop = Node('Refuse before writes', nodeid='stop')
    profile = Node('iTerm2 Python SDK\nSave preset colors if changed; read back the saved profile', nodeid='profile')
    files = Node('Herdr TOML → agnoster selection → Pi JSON\nSave each changed setting and read it back', nodeid='files')
    result = Node('CLI · report per-target results\nOn failure, stop without claiming rollback', nodeid='result')
    hook >> Edge(label='1. Run explicit palette command', style='dotted') >> preflight
    preflight >> Edge(label='Setup rejected', style='dotted') >> stop
    preflight >> Edge(label='2. All checks pass', style='dotted') >> profile
    profile >> Edge(label='3. Profile verified', style='dotted') >> files
    profile >> Edge(label='Profile save or readback failed', style='dotted') >> result
    files >> Edge(label='4. Completion or first failure', style='dotted') >> result
    Node('Legend: dotted arrow = ordered runtime interaction', nodeid='legend', shape='note')
