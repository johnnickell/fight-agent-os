"""Render the native Build recovery flow"""
from pathlib import Path

from diagrams import Diagram, Edge, Node

SOURCE = 'eefc324c37acf8dd5e130402488cb3326efcc13c'

with Diagram(
    'Continue a Build by TASK ID\nExisting implementation · ' + SOURCE,
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '17', 'pad': '0.25', 'ranksep': '0.65', 'labelloc': 't'},
    node_attr={'fontname': 'DejaVu Sans', 'fontsize': '12', 'shape': 'box', 'style': 'rounded',
               'fixedsize': 'false', 'width': '2.9', 'height': '0.60', 'margin': '0.15', 'labelloc': 'c'},
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '10'},
):
    terminal = Node('Native Pi terminal\nworkflow-extension.ts', nodeid='terminal')
    evidence = Node('Run and owner lookup · repair-owner.mjs\nNative intake or saved SDK outcomes\nMatch Pi history, ledger and context', nodeid='evidence')
    paused = Node('No dispatch or replacement\nUse the active owner or reconcile evidence', nodeid='paused')
    owner = Node('Original Pi Build session\nRestore the selection and checkpoint\nKeep the original run and scope', nodeid='owner')
    admission = Node('fight_build_stage · history.mjs\nCheck checkout, candidate and accounting\nAdvanced legacy Engineer: Review only', nodeid='admission')
    terminal >> Edge(label='1. Check the task lock and find the run', style='dotted') >> evidence
    evidence >> Edge(label='Hold', style='dotted') >> paused
    evidence >> Edge(label='2. Claim the task lock for the exact run\nOpen the original session', style='dotted') >> owner
    owner >> Edge(label='3. Coordinator requests the next stage\nNo replay or recovery debit', style='dotted') >> admission
    Node('Legend: dotted arrow = runtime interaction; this is not a verdict.', nodeid='legend', shape='note')
