"""Render how Fight saves two independent theme defaults (TASK-00792)"""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Fight theme defaults', filename=str(Path(__file__).with_suffix('')), outformat='png',
    show=False, direction='LR', graph_attr={'pad': '0.35', 'fontsize': '18'},
    node_attr={'shape': 'box', 'width': '2.4', 'height': '0.8', 'fontsize': '12', 'style': 'rounded', 'fixedsize': 'false', 'labelloc': 'c'},
    edge_attr={'fontsize': '11'},
):
    command = Node('fight-theme <palette>\nValidate both settings first', nodeid='command')
    settings = Node('Pi user settings.json\nOnly theme changes', nodeid='settings')
    selection = Node('agnoster selection file\nOne palette name', nodeid='selection')
    pi = Node('New Pi session\nLoads saved theme', nodeid='pi')
    shell = Node('New interactive zsh\nHook loads agnoster colors', nodeid='shell')
    command >> Edge(label='verified save') >> settings
    command >> Edge(label='verified save') >> selection
    settings >> Edge(label='read at startup') >> pi
    selection >> Edge(label='read at startup') >> shell
